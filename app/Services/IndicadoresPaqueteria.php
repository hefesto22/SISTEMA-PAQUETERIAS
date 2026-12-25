<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EstadoPaquete;
use App\Enums\Periodo;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappEnvio;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Números de Inicio, Pagos y Métricas, con la misma lógica del sistema de
 * referencia: cada número cuenta por SU fecha.
 *
 *  - Total, pendiente y vendido ........ fecha de creación del paquete.
 *  - Cobrado ............................ fecha de pago (pagado o despachado).
 *  - Despachado ......................... fecha de despacho.
 *  - Abandonado ......................... fecha en que se dio por abandonado.
 *  - Vencidos (Inicio) .................. fecha de vencimiento dentro del periodo.
 *  - Por cobrar y vencido (Métricas) .... a hoy, sin importar el periodo.
 *
 * Siempre respeta lo que el usuario puede ver (una vendedora, solo lo suyo)
 * y el vendedor elegido en el filtro.
 */
final class IndicadoresPaqueteria
{
    /** Rangos de días de atraso para la deuda por antigüedad. */
    public const TRAMOS_ANTIGUEDAD = [
        'al_dia' => 'Al día',
        'd1_7'   => '1-7d',
        'd8_15'  => '8-15d',
        'd16_30' => '16-30d',
        'd31_60' => '31-60d',
        'd60'    => '60+d',
    ];

    /** Un pago cuenta como recuperado si llega en estos días tras el recordatorio. */
    public const DIAS_RECUPERACION = 14;

    /** Granularidades de la gráfica de evolución. */
    public const GRANULARIDADES = [
        'auto'  => 'Auto',
        'day'   => 'Día',
        'week'  => 'Semana',
        'month' => 'Mes',
    ];

    public function __construct(
        public readonly User $usuario,
        public readonly ?CarbonImmutable $desde = null,
        public readonly ?CarbonImmutable $hasta = null,
        public readonly ?int $vendedorId = null,
    ) {}

    /**
     * @param array<string, mixed>|null $filtros Estado del formulario de filtros de la página
     */
    public static function desdeFiltros(User $usuario, ?array $filtros, Periodo $periodoPredeterminado = Periodo::EsteMes): self
    {
        $filtros ??= [];

        $periodo = Periodo::tryFrom((string) ($filtros['periodo'] ?? '')) ?? $periodoPredeterminado;
        [$desde, $hasta] = $periodo->rango($filtros['desde'] ?? null, $filtros['hasta'] ?? null);

        $vendedor = $filtros['vendedor_id'] ?? null;
        $vendedorId = ! $usuario->veSoloLoSuyo() && is_numeric($vendedor) ? (int) $vendedor : null;

        return new self($usuario, $desde, $hasta, $vendedorId);
    }

    public function descripcionPeriodo(): string
    {
        return Periodo::describir($this->desde, $this->hasta);
    }

    // ─── Consultas base ───────────────────────────────────────

    /**
     * Visibilidad del usuario + vendedor del filtro (sin periodo).
     * Sirve también dentro de whereHas/withSum sobre la relación paquetes.
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function alcance(Builder $query): Builder
    {
        $query->visiblePara($this->usuario);

        if ($this->vendedorId !== null) {
            $query->where('vendedor_id', $this->vendedorId);
        }

        return $query;
    }

    /**
     * Alcance + periodo por fecha de creación.
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function enPeriodo(Builder $query): Builder
    {
        return $this->alcance($query)->creadosEntre($this->desde, $this->hasta);
    }

    /**
     * Alcance + periodo sobre otra fecha (pagado_at, despachado_at…).
     *
     * @param Builder<Paquete> $query
     * @param 'pagado_at'|'despachado_at'|'abandonado_at' $columna
     *
     * @return Builder<Paquete>
     */
    public function porFecha(Builder $query, string $columna): Builder
    {
        $this->alcance($query);

        if ($this->desde !== null) {
            $query->where($columna, '>=', $this->desde);
        }

        if ($this->hasta !== null) {
            $query->where($columna, '<=', $this->hasta);
        }

        return $query;
    }

    /**
     * @return Builder<Paquete>
     */
    public function paquetes(): Builder
    {
        return $this->alcance(Paquete::query());
    }

    /**
     * @return Builder<Paquete>
     */
    public function paquetesDelPeriodo(): Builder
    {
        return $this->enPeriodo(Paquete::query());
    }

    /**
     * Cobrados (pagados o despachados) con fecha de pago dentro del periodo.
     *
     * @return Builder<Paquete>
     */
    public function cobradosDelPeriodo(): Builder
    {
        return $this->porFecha(Paquete::query()->cobrados(), 'pagado_at');
    }

    /**
     * Pendientes vencidos cuya fecha de vencimiento cae dentro del periodo.
     *
     * @return Builder<Paquete>
     */
    public function vencidosDelPeriodo(): Builder
    {
        $query = $this->paquetes()->vencidos();

        if ($this->desde !== null) {
            $query->whereDate('vence_at', '>=', $this->desde->toDateString());
        }

        if ($this->hasta !== null) {
            $query->whereDate('vence_at', '<=', $this->hasta->toDateString());
        }

        return $query;
    }

    // ─── Inicio ───────────────────────────────────────────────

    /**
     * Las tarjetas de Inicio.
     *
     * @return array{
     *     total: array{cantidad: int, monto: float},
     *     pendiente: array{cantidad: int, monto: float},
     *     cobrado: array{cantidad: int, monto: float},
     *     despachado: array{cantidad: int, monto: float},
     *     abandonado: array{cantidad: int, monto: float},
     *     vencidos: array{cantidad: int, monto: float}
     * }
     */
    public function inicio(): array
    {
        return [
            'total'      => $this->contarYSumar($this->paquetesDelPeriodo()->where('estado', '<>', EstadoPaquete::Abandonado)),
            'pendiente'  => $this->contarYSumar($this->paquetesDelPeriodo()->where('estado', EstadoPaquete::Pendiente)),
            'cobrado'    => $this->contarYSumar($this->cobradosDelPeriodo()),
            'despachado' => $this->contarYSumar($this->porFecha(Paquete::query()->where('estado', EstadoPaquete::Despachado), 'despachado_at')),
            'abandonado' => $this->contarYSumar($this->porFecha(Paquete::query()->where('estado', EstadoPaquete::Abandonado), 'abandonado_at')),
            'vencidos'   => $this->contarYSumar($this->vencidosDelPeriodo()),
        ];
    }

    // ─── Métricas ─────────────────────────────────────────────

    /**
     * Los ocho indicadores de Métricas.
     *
     * @return array{
     *     vendido: array{cantidad: int, monto: float},
     *     cobrado: array{cantidad: int, monto: float},
     *     por_cobrar: array{cantidad: int, monto: float},
     *     vencido: array{cantidad: int, monto: float},
     *     abandonados: array{cantidad: int, monto: float},
     *     ticket_promedio: float,
     *     tasa_cobro: float,
     *     dias_para_pagar: float|null
     * }
     */
    public function metricas(): array
    {
        // Vendido = todo lo creado en el periodo, también lo que luego se abandonó
        $vendido = $this->contarYSumar($this->paquetesDelPeriodo());
        $cobrado = $this->contarYSumar($this->cobradosDelPeriodo());
        $deuda = $this->deudaActual();

        $dias = $this->fila(
            $this->cobradosDelPeriodo(),
            'avg(extract(epoch from (pagado_at - created_at)) / 86400) as dias',
        )['dias'] ?? null;

        return [
            'vendido'         => $vendido,
            'cobrado'         => $cobrado,
            'por_cobrar'      => ['cantidad' => $deuda['cantidad'], 'monto' => $deuda['monto']],
            'vencido'         => ['cantidad' => $deuda['vencido_cantidad'], 'monto' => $deuda['vencido_monto']],
            'abandonados'     => $this->contarYSumar($this->porFecha(Paquete::query()->where('estado', EstadoPaquete::Abandonado), 'abandonado_at')),
            'ticket_promedio' => $vendido['cantidad'] > 0 ? $vendido['monto'] / $vendido['cantidad'] : 0.0,
            'tasa_cobro'      => $vendido['monto'] > 0 ? $cobrado['monto'] / $vendido['monto'] : 0.0,
            'dias_para_pagar' => $dias !== null ? (float) $dias : null,
        ];
    }

    /**
     * Paquetes creados en el periodo según su estado actual, de más a menos.
     *
     * @return array<string, array{cantidad: int, monto: float}> valor del estado => totales
     */
    public function paquetesPorEstado(): array
    {
        $filas = $this->paquetesDelPeriodo()
            ->toBase()
            ->selectRaw('estado, count(*) as cantidad, coalesce(sum(precio), 0) as monto')
            ->groupBy('estado')
            ->get();

        $porEstado = [];

        foreach (EstadoPaquete::cases() as $estado) {
            $porEstado[$estado->value] = ['cantidad' => 0, 'monto' => 0.0];
        }

        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $porEstado[(string) $datos['estado']] = [
                'cantidad' => (int) $datos['cantidad'],
                'monto'    => (float) $datos['monto'],
            ];
        }

        uasort($porEstado, fn (array $a, array $b): int => $b['cantidad'] <=> $a['cantidad']);

        return $porEstado;
    }

    /**
     * Venta y cobro de cada vendedor en el periodo, de mayor a menor venta.
     *
     * @return list<array{vendedor_id: int, nombre: string, paquetes: int, vendido: float, cobrado: float, abandonados: int, proporcion: float}>
     */
    public function topVendedores(int $limite = 10): array
    {
        $ventas = $this->paquetesDelPeriodo()
            ->whereNotNull('vendedor_id')
            ->toBase()
            ->selectRaw("vendedor_id, count(*) as paquetes, coalesce(sum(precio), 0) as vendido, count(*) filter (where estado = 'abandonado') as abandonados")
            ->groupBy('vendedor_id')
            ->orderByDesc('vendido')
            ->limit($limite)
            ->get();

        $ids = $ventas->map(fn (object $fila): int => (int) ((array) $fila)['vendedor_id'])->all();

        $cobros = $this->cobradosDelPeriodo()
            ->whereIn('vendedor_id', $ids)
            ->toBase()
            ->selectRaw('vendedor_id, coalesce(sum(precio), 0) as cobrado')
            ->groupBy('vendedor_id')
            ->pluck('cobrado', 'vendedor_id');

        $nombres = User::query()->whereIn('id', $ids)->pluck('name', 'id');

        $filas = [];
        $mayor = 0.0;

        foreach ($ventas as $venta) {
            $datos = (array) $venta;
            $id = (int) $datos['vendedor_id'];
            $vendido = (float) $datos['vendido'];
            $mayor = max($mayor, $vendido);

            $filas[] = [
                'vendedor_id' => $id,
                'nombre'      => (string) ($nombres[$id] ?? 'Sin nombre'),
                'paquetes'    => (int) $datos['paquetes'],
                'vendido'     => $vendido,
                'cobrado'     => (float) ($cobros[$id] ?? 0),
                'abandonados' => (int) $datos['abandonados'],
                'proporcion'  => 0.0,
            ];
        }

        foreach ($filas as $i => $fila) {
            $filas[$i]['proporcion'] = $mayor > 0 ? $fila['vendido'] / $mayor : 0.0;
        }

        return $filas;
    }

    /**
     * Recordatorios de pago enviados en el periodo y cuántos paquetes se
     * pagaron después. Cada paquete cuenta una vez, aunque tuviera varios.
     *
     * @return array{enviados: int, paquetes: int, recuperados: int}
     */
    public function recordatorios(): array
    {
        $query = WhatsappEnvio::query()
            ->recordatoriosEnviados()
            ->join('paquetes', 'paquetes.id', '=', 'whatsapp_envios.paquete_id')
            ->whereIn('paquetes.id', $this->paquetes()->select('id'));

        if ($this->desde !== null) {
            $query->where('whatsapp_envios.created_at', '>=', $this->desde);
        }

        if ($this->hasta !== null) {
            $query->where('whatsapp_envios.created_at', '<=', $this->hasta);
        }

        $fila = (array) $query->toBase()->selectRaw(
            'count(*) as enviados,
             count(distinct paquetes.id) as paquetes,
             count(distinct paquetes.id) filter (
                 where paquetes.pagado_at between whatsapp_envios.created_at
                 and whatsapp_envios.created_at + make_interval(days => ?)
             ) as recuperados',
            [self::DIAS_RECUPERACION],
        )->first();

        return [
            'enviados'    => (int) ($fila['enviados'] ?? 0),
            'paquetes'    => (int) ($fila['paquetes'] ?? 0),
            'recuperados' => (int) ($fila['recuperados'] ?? 0),
        ];
    }

    // ─── Pagos y deuda ────────────────────────────────────────

    /**
     * Pendientes vencidos a hoy (no depende del periodo).
     *
     * @return array{cantidad: int, monto: float}
     */
    public function vencidos(): array
    {
        return $this->contarYSumar($this->paquetes()->vencidos());
    }

    /**
     * Deuda a hoy: todo lo pendiente, cuánto ya venció y cuántos clientes deben.
     *
     * @return array{cantidad: int, monto: float, clientes: int, vencido_cantidad: int, vencido_monto: float}
     */
    public function deudaActual(): array
    {
        return $this->deuda($this->paquetes());
    }

    /**
     * Deuda de los paquetes creados en el periodo (pantalla de Pagos).
     *
     * @return array{cantidad: int, monto: float, clientes: int, vencido_cantidad: int, vencido_monto: float}
     */
    public function deudaDelPeriodo(): array
    {
        return $this->deuda($this->paquetesDelPeriodo());
    }

    /**
     * Deuda pendiente a hoy repartida por días de atraso.
     *
     * @return array<string, float> clave de TRAMOS_ANTIGUEDAD => monto
     */
    public function deudaPorAntiguedad(): array
    {
        $hoy = CarbonImmutable::today()->toDateString();

        $fila = $this->fila(
            $this->paquetes()->where('estado', EstadoPaquete::Pendiente),
            'coalesce(sum(precio) filter (where vence_at >= cast(? as date)), 0) as al_dia,
             coalesce(sum(precio) filter (where cast(? as date) - vence_at between 1 and 7), 0) as d1_7,
             coalesce(sum(precio) filter (where cast(? as date) - vence_at between 8 and 15), 0) as d8_15,
             coalesce(sum(precio) filter (where cast(? as date) - vence_at between 16 and 30), 0) as d16_30,
             coalesce(sum(precio) filter (where cast(? as date) - vence_at between 31 and 60), 0) as d31_60,
             coalesce(sum(precio) filter (where cast(? as date) - vence_at > 60), 0) as d60',
            array_fill(0, 6, $hoy),
        );

        $tramos = [];

        foreach (array_keys(self::TRAMOS_ANTIGUEDAD) as $clave) {
            $tramos[$clave] = (float) ($fila[$clave] ?? 0);
        }

        return $tramos;
    }

    // ─── Evolución ────────────────────────────────────────────

    /**
     * Vendido (paquetes creados) contra cobrado (pagos registrados), por día,
     * semana o mes. "auto" elige según lo largo del periodo.
     *
     * @return array{etiquetas: list<string>, vendido: list<float>, cobrado: list<float>, unidad: 'day'|'week'|'month'}
     */
    public function evolucion(string $granularidad = 'auto'): array
    {
        $hasta = ($this->hasta ?? CarbonImmutable::now())->endOfDay();
        $desde = $this->desde ?? $this->primerPaquete() ?? $hasta->subDays(29)->startOfDay();

        if ($hasta->greaterThan(CarbonImmutable::now()->endOfDay())) {
            $hasta = CarbonImmutable::now()->endOfDay();
        }

        if ($desde->greaterThan($hasta)) {
            $desde = $hasta->startOfDay();
        }

        $unidad = match ($granularidad) {
            'day'   => 'day',
            'week'  => 'week',
            'month' => 'month',
            default => self::unidadAutomatica($desde, $hasta),
        };

        $vendido = $this->sumaPorTramo(
            $this->paquetes()->whereBetween('created_at', [$desde, $hasta]),
            'created_at',
            $unidad,
        );

        $cobrado = $this->sumaPorTramo(
            $this->paquetes()->cobrados()->whereBetween('pagado_at', [$desde, $hasta]),
            'pagado_at',
            $unidad,
        );

        $inicio = match ($unidad) {
            'week'  => $desde->startOfWeek(CarbonInterface::MONDAY),
            'month' => $desde->startOfMonth(),
            default => $desde->startOfDay(),
        };

        $serie = ['etiquetas' => [], 'vendido' => [], 'cobrado' => [], 'unidad' => $unidad];

        for ($fecha = $inicio; $fecha->lessThanOrEqualTo($hasta); $fecha = self::siguienteTramo($fecha, $unidad)) {
            $clave = $fecha->format('Y-m-d');

            $serie['etiquetas'][] = self::etiquetaTramo($fecha, $unidad);
            $serie['vendido'][] = round($vendido[$clave] ?? 0.0, 2);
            $serie['cobrado'][] = round($cobrado[$clave] ?? 0.0, 2);
        }

        return $serie;
    }

    // ─── Internos ─────────────────────────────────────────────

    /**
     * @param Builder<Paquete> $query
     *
     * @return array{cantidad: int, monto: float}
     */
    private function contarYSumar(Builder $query): array
    {
        $fila = $this->fila($query, 'count(*) as cantidad, coalesce(sum(precio), 0) as monto');

        return [
            'cantidad' => (int) ($fila['cantidad'] ?? 0),
            'monto'    => (float) ($fila['monto'] ?? 0),
        ];
    }

    /**
     * @param Builder<Paquete> $base
     *
     * @return array{cantidad: int, monto: float, clientes: int, vencido_cantidad: int, vencido_monto: float}
     */
    private function deuda(Builder $base): array
    {
        $hoy = CarbonImmutable::today()->toDateString();

        $fila = $this->fila(
            $base->where('estado', EstadoPaquete::Pendiente),
            'count(*) as cantidad, coalesce(sum(precio), 0) as monto, count(distinct cliente_id) as clientes,
             count(*) filter (where vence_at < ?) as vencido_cantidad,
             coalesce(sum(precio) filter (where vence_at < ?), 0) as vencido_monto',
            [$hoy, $hoy],
        );

        return [
            'cantidad'         => (int) ($fila['cantidad'] ?? 0),
            'monto'            => (float) ($fila['monto'] ?? 0),
            'clientes'         => (int) ($fila['clientes'] ?? 0),
            'vencido_cantidad' => (int) ($fila['vencido_cantidad'] ?? 0),
            'vencido_monto'    => (float) ($fila['vencido_monto'] ?? 0),
        ];
    }

    /**
     * @param Builder<Paquete> $query
     * @param literal-string $select
     * @param list<mixed> $bindings
     *
     * @return array<string, mixed>
     */
    private function fila(Builder $query, string $select, array $bindings = []): array
    {
        $fila = $query->toBase()->selectRaw($select, $bindings)->first();

        return $fila !== null ? (array) $fila : [];
    }

    /**
     * @param Builder<Paquete> $query
     * @param 'created_at'|'pagado_at' $columna
     * @param 'day'|'week'|'month' $unidad
     *
     * @return array<string, float> 'Y-m-d' del inicio del tramo => monto
     */
    private function sumaPorTramo(Builder $query, string $columna, string $unidad): array
    {
        $filas = $query->toBase()
            ->selectRaw("to_char(date_trunc('{$unidad}', {$columna}), 'YYYY-MM-DD') as tramo, sum(precio) as monto")
            ->groupByRaw('1')
            ->get();

        $montos = [];

        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $montos[(string) $datos['tramo']] = (float) $datos['monto'];
        }

        return $montos;
    }

    /**
     * Hasta 2 meses por día, hasta un año por semana, más por mes.
     *
     * @return 'day'|'week'|'month'
     */
    private static function unidadAutomatica(CarbonImmutable $desde, CarbonImmutable $hasta): string
    {
        $dias = (int) $desde->diffInDays($hasta) + 1;

        return match (true) {
            $dias <= 62  => 'day',
            $dias <= 366 => 'week',
            default      => 'month',
        };
    }

    /**
     * @param 'day'|'week'|'month' $unidad
     */
    private static function siguienteTramo(CarbonImmutable $fecha, string $unidad): CarbonImmutable
    {
        return match ($unidad) {
            'week'  => $fecha->addWeek(),
            'month' => $fecha->addMonthNoOverflow(),
            default => $fecha->addDay(),
        };
    }

    /**
     * "1 dic", "Sem. 1 dic", "dic 2026".
     *
     * @param 'day'|'week'|'month' $unidad
     */
    private static function etiquetaTramo(CarbonImmutable $fecha, string $unidad): string
    {
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $mes = $meses[$fecha->month - 1];

        return match ($unidad) {
            'week'  => "Sem. {$fecha->day} {$mes}",
            'month' => "{$mes} {$fecha->year}",
            default => "{$fecha->day} {$mes}",
        };
    }

    private function primerPaquete(): ?CarbonImmutable
    {
        $primero = $this->paquetes()->min('created_at');

        return $primero !== null ? CarbonImmutable::parse((string) $primero)->startOfDay() : null;
    }
}
