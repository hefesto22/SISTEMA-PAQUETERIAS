<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Models\Cliente;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Models\PaqueteMovimiento;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappPlantilla;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Support\Icons\Heroicon;

/**
 * Lo que cuenta la ficha de un paquete en palabras: en qué paso va, cómo va
 * el pago y todo lo que ha pasado con él.
 *
 * @phpstan-type Paso array{titulo: string, detalle: string, hora: string|null, color: 'success'|'danger'|'warning'|'gray'}
 * @phpstan-type Suceso array{tipo: 'whatsapp'|'cambio', titulo: string, detalle: string, momento: CarbonImmutable, icono: Heroicon, color: string, error: string|null, reintentar: int|null}
 */
final readonly class FichaPaquete
{
    private const AVISOS = [
        WhatsappPlantilla::PAQUETE_LISTO     => 'Aviso de paquete listo',
        WhatsappPlantilla::PAQUETE_PAGADO    => 'Aviso de pago recibido',
        WhatsappPlantilla::RECORDATORIO_PAGO => 'Recordatorio de pago',
    ];

    public function __construct(private Paquete $paquete) {}

    /**
     * El cliente aunque esté archivado: el paquete sigue siendo suyo.
     */
    public function cliente(): ?Cliente
    {
        return $this->paquete->cliente()->withTrashed()->with('telefonoPrincipal')->first();
    }

    /**
     * Los tres pasos de un paquete: listo, pago y despacho.
     *
     * @return array{Paso, Paso, Paso}
     */
    public function pasos(): array
    {
        $paquete = $this->paquete;

        return [
            self::hecho('Paquete listo', $paquete->created_at),
            match (true) {
                $paquete->estaCobrado()                        => self::hecho('Pagado', $paquete->pagado_at),
                $paquete->estado === EstadoPaquete::Abandonado => [...self::hecho('Abandonado', $paquete->abandonado_at), 'color' => 'gray'],
                $paquete->estaVencido()                        => self::pendiente('Falta el pago', 'Venció el '.Formato::fecha($paquete->vence_at), 'danger'),
                default                                        => self::pendiente('Falta el pago', 'Vence el '.Formato::fecha($paquete->vence_at), 'warning'),
            },
            match ($paquete->estado) {
                EstadoPaquete::Despachado => self::hecho('Despachado', $paquete->despachado_at),
                EstadoPaquete::Pagado     => self::pendiente('Falta el despacho', 'Entregarlo o enviarlo'),
                EstadoPaquete::Pendiente  => self::pendiente('Despacho', 'Después del pago'),
                EstadoPaquete::Abandonado => self::pendiente('Despacho', 'No se entregó'),
            },
        ];
    }

    public function etiquetaDelTotal(): string
    {
        return match (true) {
            $this->paquete->estaCobrado()                        => 'Total cobrado',
            $this->paquete->estado === EstadoPaquete::Abandonado => 'Total sin cobrar',
            default                                              => 'Total por cobrar',
        };
    }

    /**
     * Cómo va (o cómo fue) el pago respecto al vencimiento.
     *
     * @return array{texto: string, color: 'success'|'danger'|'warning'|'gray'}
     */
    public function comoVaElPago(): array
    {
        $paquete = $this->paquete;

        if ($paquete->estado === EstadoPaquete::Abandonado) {
            return ['texto' => 'Nadie lo reclamó', 'color' => 'gray'];
        }

        if ($paquete->estaVencido()) {
            return ['texto' => self::dias($paquete->diasVencido()).' de atraso', 'color' => 'danger'];
        }

        // Días que quedaban para el vencimiento: al pagar, o a hoy si no ha pagado
        $desde = CarbonImmutable::parse($paquete->pagado_at ?? now())->startOfDay();
        $dias = (int) $desde->diffInDays(CarbonImmutable::parse($paquete->vence_at)->startOfDay());

        if ($paquete->pagado_at === null) {
            return [
                'texto' => match ($dias) {
                    0       => 'Vence hoy',
                    1       => 'Vence mañana',
                    default => 'Vence en '.self::dias($dias),
                },
                'color' => $dias <= 2 ? 'warning' : 'gray',
            ];
        }

        return match (true) {
            $dias > 0 => ['texto' => 'Pagó '.self::dias($dias).' antes de vencer', 'color' => 'success'],
            $dias < 0 => ['texto' => 'Pagó con '.self::dias(-$dias).' de atraso', 'color' => 'warning'],
            default   => ['texto' => 'Pagó el día que vencía', 'color' => 'success'],
        };
    }

    /**
     * Lo mismo en corto, para la lista: cuánto falta o cuándo pagó, y la fecha.
     *
     * @return array{texto: string, detalle: string, color: 'success'|'danger'|'warning'|'gray'|null}
     */
    public function plazoEnLaLista(): array
    {
        $paquete = $this->paquete;

        if ($paquete->estado === EstadoPaquete::Abandonado) {
            return ['texto' => 'Nadie lo reclamó', 'detalle' => Formato::fecha($paquete->abandonado_at), 'color' => 'gray'];
        }

        if ($paquete->pagado_at !== null) {
            $dias = (int) CarbonImmutable::parse($paquete->pagado_at)->startOfDay()->diffInDays(CarbonImmutable::today());

            return [
                'texto' => match ($dias) {
                    0       => 'Pagó hoy',
                    1       => 'Pagó ayer',
                    default => 'Pagó hace '.self::dias($dias),
                },
                'detalle' => Formato::fecha($paquete->pagado_at),
                'color'   => 'gray',
            ];
        }

        $pago = $this->comoVaElPago();

        return [
            'texto'   => $pago['texto'],
            'detalle' => ($paquete->estaVencido() ? 'Venció el ' : '').Formato::fecha($paquete->vence_at),
            // Si falta bastante no se colorea: solo resalta lo que apura
            'color' => $pago['color'] === 'gray' ? null : $pago['color'],
        ];
    }

    public function etiquetaDelVencimiento(): string
    {
        return match (true) {
            $this->paquete->estado !== EstadoPaquete::Pendiente => 'Vencía',
            $this->paquete->estaVencido()                       => 'Venció',
            default                                             => 'Vence',
        };
    }

    /**
     * "7 días más 6 de gracia".
     */
    public function plazo(): string
    {
        $gracia = $this->paquete->dias_gracia;

        return self::dias(Paquete::diasBaseVencimiento()).($gracia > 0 ? " más {$gracia} de gracia" : ' de plazo');
    }

    public function creadoPor(): string
    {
        $primero = $this->paquete->movimientos()->reorder()->oldest('id')->with('usuario')->first();

        return self::por($primero?->usuario);
    }

    /**
     * Mensajes de WhatsApp y cambios de estado en una sola lista, del más
     * nuevo al más viejo.
     *
     * @return list<Suceso>
     */
    public function actividad(): array
    {
        $sucesos = [];

        foreach ($this->paquete->envios()->with(['usuario', 'plantilla'])->get() as $envio) {
            $sucesos[] = self::mensaje($envio);
        }

        foreach ($this->paquete->movimientos()->with('usuario')->get() as $movimiento) {
            $sucesos[] = self::cambio($movimiento);
        }

        // El orden es estable: a la misma hora, el aviso queda encima del cambio que lo causó
        usort($sucesos, fn (array $a, array $b): int => $b['momento']->getTimestamp() <=> $a['momento']->getTimestamp());

        return $sucesos;
    }

    /**
     * Un mensaje recién puesto en cola: la pantalla se refresca sola hasta
     * saber si salió.
     */
    public function hayMensajeEnCamino(): bool
    {
        return $this->paquete->envios()
            ->where('estado', EstadoEnvio::EnCola)
            ->where('updated_at', '>=', now()->subMinutes(2))
            ->exists();
    }

    /**
     * @return Suceso
     */
    private static function mensaje(WhatsappEnvio $envio): array
    {
        $fallo = $envio->estado === EstadoEnvio::Fallido;
        $quien = $envio->motivo === MotivoEnvio::Manual && $envio->usuario !== null ? ' por '.$envio->usuario->name : '';
        $desde = $envio->desde !== null ? ' desde '.ClienteTelefono::formatear($envio->desde) : '';
        $telefono = ClienteTelefono::formatear($envio->telefono);

        return [
            'tipo'    => 'whatsapp',
            'titulo'  => self::AVISOS[$envio->plantilla_clave] ?? $envio->plantilla->nombre ?? $envio->plantilla_clave,
            'detalle' => match ($envio->estado) {
                EstadoEnvio::EnCola    => "WhatsApp en camino a {$telefono}",
                EstadoEnvio::Enviado   => "WhatsApp enviado a {$telefono}",
                EstadoEnvio::Entregado => "WhatsApp entregado a {$telefono}",
                EstadoEnvio::Leido     => 'WhatsApp leído por el cliente',
                EstadoEnvio::Fallido   => 'El WhatsApp no salió',
            }.$desde.$quien.($envio->simulado ? ' (de prueba)' : ''),
            'momento'    => CarbonImmutable::parse($envio->enviado_at ?? $envio->created_at),
            'icono'      => $fallo ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedChatBubbleLeftEllipsis,
            'color'      => $fallo ? 'danger' : 'info',
            'error'      => $envio->error,
            'reintentar' => $fallo ? $envio->id : null,
        ];
    }

    /**
     * @return Suceso
     */
    private static function cambio(PaqueteMovimiento $movimiento): array
    {
        $creado = $movimiento->estado_anterior === null;
        $nota = $creado ? null : $movimiento->nota;

        return [
            'tipo'   => 'cambio',
            'titulo' => $creado ? 'Paquete creado' : match ($movimiento->estado_nuevo) {
                EstadoPaquete::Pendiente  => 'Devuelto a pendiente',
                EstadoPaquete::Pagado     => 'Marcado como pagado',
                EstadoPaquete::Despachado => 'Marcado como despachado',
                EstadoPaquete::Abandonado => 'Marcado como abandonado',
            },
            'detalle'    => self::por($movimiento->usuario).(filled($nota) ? ". Nota: {$nota}" : ''),
            'momento'    => CarbonImmutable::parse($movimiento->created_at),
            'icono'      => $creado ? Heroicon::OutlinedCube : $movimiento->estado_nuevo->getIcon(),
            'color'      => $creado ? 'gray' : $movimiento->estado_nuevo->getColor(),
            'error'      => null,
            'reintentar' => null,
        ];
    }

    /**
     * @return Paso
     */
    private static function hecho(string $titulo, ?CarbonInterface $momento): array
    {
        return ['titulo' => $titulo, 'detalle' => Formato::fecha($momento), 'hora' => Formato::hora($momento), 'color' => 'success'];
    }

    /**
     * @param 'success'|'danger'|'warning'|'gray' $color
     *
     * @return Paso
     */
    private static function pendiente(string $titulo, string $detalle, string $color = 'gray'): array
    {
        return ['titulo' => $titulo, 'detalle' => $detalle, 'hora' => null, 'color' => $color];
    }

    private static function por(?User $usuario): string
    {
        return 'Por '.($usuario->name ?? 'el sistema');
    }

    private static function dias(int $dias): string
    {
        return Formato::cantidad($dias, 'día', 'días');
    }
}
