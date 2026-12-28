<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Exceptions\DiasGraciaNoEditablesException;
use App\Domain\Exceptions\TransicionEstadoInvalidaException;
use App\Enums\EstadoPaquete;
use App\Events\EstadoPaqueteRegistrado;
use App\Traits\HasAuditFields;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PaqueteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Paquete de prendas apartadas por un cliente.
 *
 * Reglas:
 *  - Al crearse recibe su código (PKG-015093) y la fecha de vencimiento:
 *    fecha de creación + días base (config/paqueteria.php) + días de gracia.
 *  - Si no se indica vendedor, toma el del cliente.
 *  - El estado solo cambia con cambiarEstado(), que valida el ciclo de vida
 *    y deja el movimiento en el historial.
 *
 * @property EstadoPaquete $estado
 * @property CarbonInterface $vence_at
 * @property CarbonInterface|null $pagado_at
 * @property CarbonInterface|null $despachado_at
 * @property CarbonInterface|null $abandonado_at
 */
class Paquete extends Model
{
    use HasAuditFields;

    /** @use HasFactory<PaqueteFactory> */
    use HasFactory;

    use LogsActivity;
    use SoftDeletes;

    protected $table = 'paquetes';

    /** @var list<string> */
    protected $fillable = [
        'cliente_id',
        'vendedor_id',
        'descripcion',
        'precio',
        'cantidad_prendas',
        'dias_gracia',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'estado'           => 'pendiente',
        'cantidad_prendas' => 1,
        'dias_gracia'      => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado'           => EstadoPaquete::class,
            'precio'           => 'decimal:2',
            'cantidad_prendas' => 'integer',
            'dias_gracia'      => 'integer',
            'vence_at'         => 'date',
            'pagado_at'        => 'datetime',
            'despachado_at'    => 'datetime',
            'abandonado_at'    => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Paquete $paquete): void {
            if ($paquete->vendedor_id === null) {
                $paquete->vendedor_id = Cliente::query()->whereKey($paquete->cliente_id)->value('vendedor_id');
            }

            $paquete->vence_at = $paquete->calcularVencimiento();
        });

        static::created(function (Paquete $paquete): void {
            $paquete->codigo = self::formatearCodigo((int) $paquete->getKey());
            $paquete->saveQuietly();

            $paquete->movimientos()->create([
                'estado_anterior' => null,
                'estado_nuevo'    => $paquete->estado,
                'nota'            => 'Paquete creado',
                'user_id'         => Auth::id(),
            ]);

            EstadoPaqueteRegistrado::dispatch($paquete, true);
        });

        static::updating(function (Paquete $paquete): void {
            if ($paquete->isDirty('dias_gracia')) {
                // La gracia solo se puede modificar mientras el paquete esté pendiente
                if ($paquete->getOriginal('estado') !== EstadoPaquete::Pendiente) {
                    throw new DiasGraciaNoEditablesException;
                }

                $paquete->vence_at = $paquete->calcularVencimiento();
            }
        });
    }

    // ─── Relaciones ───────────────────────────────────────────

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    /**
     * @return HasMany<PaqueteMovimiento, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(PaqueteMovimiento::class)->latest('created_at')->latest('id');
    }

    /**
     * Mensajes de WhatsApp de este paquete, del más nuevo al más viejo.
     *
     * @return HasMany<WhatsappEnvio, $this>
     */
    public function envios(): HasMany
    {
        return $this->hasMany(WhatsappEnvio::class)->latest('created_at')->latest('id');
    }

    // ─── Reglas de negocio ────────────────────────────────────

    public static function formatearCodigo(int $id): string
    {
        return config()->string('paqueteria.prefijo_codigo', 'PKG-')
            .str_pad((string) $id, config()->integer('paqueteria.digitos_codigo', 6), '0', STR_PAD_LEFT);
    }

    public static function diasBaseVencimiento(): int
    {
        return config()->integer('paqueteria.dias_base_vencimiento', 7);
    }

    /**
     * Fecha de creación + días base + días de gracia.
     */
    public function calcularVencimiento(): CarbonImmutable
    {
        $creado = $this->created_at !== null
            ? CarbonImmutable::parse($this->created_at)
            : CarbonImmutable::now();

        return $creado->startOfDay()->addDays(self::diasBaseVencimiento() + (int) $this->dias_gracia);
    }

    /**
     * Pendiente y con la fecha de vencimiento ya pasada.
     */
    public function estaVencido(): bool
    {
        $vence = $this->getAttribute('vence_at');

        return $this->estado === EstadoPaquete::Pendiente
            && $vence instanceof CarbonInterface
            && $vence->lt(CarbonImmutable::today());
    }

    /**
     * Pagado o despachado.
     */
    public function estaCobrado(): bool
    {
        return $this->estado->cuentaComoCobrado();
    }

    public function puedeEditarGracia(): bool
    {
        return $this->estado === EstadoPaquete::Pendiente;
    }

    public function diasVencido(): int
    {
        $vence = $this->getAttribute('vence_at');

        if (! $vence instanceof CarbonInterface || ! $this->estaVencido()) {
            return 0;
        }

        return (int) $vence->diffInDays(CarbonImmutable::today());
    }

    /**
     * Cambia el estado y deja el movimiento en el historial con el usuario
     * que lo hizo. Las fechas quedan siempre coherentes con el estado:
     *  - pagado_at: desde que se cobra (pagado o despachado); se conserva al
     *    pasar de Pagado a Despachado y se borra al volver a Pendiente o Abandonado.
     *  - despachado_at y abandonado_at: solo mientras esté en ese estado.
     *
     * @throws TransicionEstadoInvalidaException
     */
    public function cambiarEstado(EstadoPaquete $nuevo, ?string $nota = null): void
    {
        $anterior = $this->estado;
        $usuario = Auth::user();
        $esSuperAdmin = $usuario instanceof User && $usuario->esSuperAdmin();

        if (! $anterior->puedeCambiarA($nuevo, $esSuperAdmin)) {
            throw new TransicionEstadoInvalidaException($anterior, $nuevo);
        }

        DB::transaction(function () use ($anterior, $nuevo, $nota): void {
            $ahora = now();

            $this->estado = $nuevo;
            $this->pagado_at = $nuevo->cuentaComoCobrado() ? ($this->pagado_at ?? $ahora) : null;
            $this->despachado_at = $nuevo === EstadoPaquete::Despachado ? $ahora : null;
            $this->abandonado_at = $nuevo === EstadoPaquete::Abandonado ? $ahora : null;

            $this->save();

            $this->movimientos()->create([
                'estado_anterior' => $anterior,
                'estado_nuevo'    => $nuevo,
                'nota'            => filled($nota) ? $nota : null,
                'user_id'         => Auth::id(),
            ]);

            EstadoPaqueteRegistrado::dispatch($this, false);
        });
    }

    public function esVisiblePara(User $usuario): bool
    {
        return ! $usuario->veSoloLoSuyo() || $this->vendedor_id === $usuario->id;
    }

    /**
     * Configuración de Activity Log — solo cambios significativos.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['precio', 'cantidad_prendas', 'dias_gracia', 'estado', 'vendedor_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => "Paquete {$eventName}");
    }

    // ─── Scopes ───────────────────────────────────────────────

    /**
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeVisiblePara(Builder $query, User $usuario): Builder
    {
        if (! $usuario->veSoloLoSuyo()) {
            return $query;
        }

        return $query->where('vendedor_id', $usuario->id);
    }

    /**
     * Pendientes cuya fecha de vencimiento ya pasó.
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeVencidos(Builder $query): Builder
    {
        return $query
            ->where('estado', EstadoPaquete::Pendiente)
            ->whereDate('vence_at', '<', CarbonImmutable::today());
    }

    /**
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeVencenEntre(Builder $query, ?CarbonInterface $desde, ?CarbonInterface $hasta): Builder
    {
        return $query
            ->when($desde !== null, fn ($consulta) => $consulta->whereDate('vence_at', '>=', $desde))
            ->when($hasta !== null, fn ($consulta) => $consulta->whereDate('vence_at', '<=', $hasta));
    }

    /**
     * Pagados o despachados (tienen fecha de cobro).
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeCobrados(Builder $query): Builder
    {
        return $query->whereNotNull('pagado_at');
    }

    /**
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeCreadosEntre(Builder $query, ?CarbonInterface $desde, ?CarbonInterface $hasta): Builder
    {
        return $query
            ->when($desde !== null, fn ($consulta) => $consulta->where('created_at', '>=', $desde))
            ->when($hasta !== null, fn ($consulta) => $consulta->where('created_at', '<=', $hasta));
    }

    /**
     * Busca por código (PKG-015093 o solo 15093), o por nombre/teléfono del cliente.
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public function scopeBuscar(Builder $query, string $termino): Builder
    {
        $termino = trim($termino);

        $clientes = Cliente::query()->select('id')->buscar($termino);

        return $query->where(function ($consulta) use ($termino, $clientes): void {
            $consulta->where('codigo', 'ilike', "%{$termino}%")
                ->orWhereIn('cliente_id', $clientes);
        });
    }
}
