<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoEnvio;
use App\Enums\MotivoEnvio;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Un mensaje de WhatsApp a un cliente, tal como se mandó.
 *
 * @property EstadoEnvio $estado
 * @property MotivoEnvio $motivo
 * @property string $mensaje
 * @property string $plantilla_clave
 * @property string|null $telefono
 * @property string|null $desde
 * @property string|null $error
 * @property string|null $externo_id
 * @property array<string, string>|null $parametros
 * @property bool $simulado
 * @property CarbonInterface|null $enviado_at
 * @property CarbonInterface|null $entregado_at
 * @property CarbonInterface|null $leido_at
 * @property CarbonInterface|null $created_at
 * @property-read Paquete|null $paquete
 * @property-read User|null $usuario
 * @property-read WhatsappPlantilla|null $plantilla
 */
class WhatsappEnvio extends Model
{
    protected $table = 'whatsapp_envios';

    /** @var list<string> */
    protected $fillable = [
        'paquete_id',
        'plantilla_id',
        'ejecucion_id',
        'user_id',
        'plantilla_clave',
        'mensaje',
        'parametros',
        'telefono',
        'desde',
        'motivo',
        'estado',
        'error',
        'externo_id',
        'simulado',
        'clave_unica',
        'enviado_at',
        'entregado_at',
        'leido_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'motivo'       => MotivoEnvio::class,
            'estado'       => EstadoEnvio::class,
            'simulado'     => 'boolean',
            'parametros'   => 'array',
            'enviado_at'   => 'datetime',
            'entregado_at' => 'datetime',
            'leido_at'     => 'datetime',
        ];
    }

    /**
     * El paquete se muestra aunque esté archivado.
     *
     * @return BelongsTo<Paquete, $this>
     */
    public function paquete(): BelongsTo
    {
        return $this->belongsTo(Paquete::class)->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<WhatsappPlantilla, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(WhatsappPlantilla::class, 'plantilla_id');
    }

    public function marcarFallido(string $error): void
    {
        $this->update([
            'estado' => EstadoEnvio::Fallido,
            'error'  => mb_substr($error, 0, 500),
        ]);
    }

    public function esVisiblePara(User $usuario): bool
    {
        return $this->paquete?->esVisiblePara($usuario) ?? false;
    }

    // ─── Scopes ───────────────────────────────────────────────

    /**
     * Una vendedora ve los mensajes de sus paquetes; administración, todos.
     *
     * @param Builder<WhatsappEnvio> $query
     *
     * @return Builder<WhatsappEnvio>
     */
    public function scopeVisiblePara(Builder $query, User $usuario): Builder
    {
        if (! $usuario->veSoloLoSuyo()) {
            return $query;
        }

        return $query->whereIn('paquete_id', Paquete::query()->withTrashed()->visiblePara($usuario)->select('id'));
    }

    /**
     * @param Builder<WhatsappEnvio> $query
     *
     * @return Builder<WhatsappEnvio>
     */
    public function scopeFallidos(Builder $query): Builder
    {
        return $query->where('estado', EstadoEnvio::Fallido);
    }

    /**
     * @param Builder<WhatsappEnvio> $query
     *
     * @return Builder<WhatsappEnvio>
     */
    public function scopeAutomaticos(Builder $query): Builder
    {
        return $query->where('motivo', '<>', MotivoEnvio::Manual);
    }

    /**
     * @param Builder<WhatsappEnvio> $query
     *
     * @return Builder<WhatsappEnvio>
     */
    public function scopeManuales(Builder $query): Builder
    {
        return $query->where('motivo', MotivoEnvio::Manual);
    }

    /**
     * Recordatorios de pago que sí salieron.
     *
     * @param Builder<WhatsappEnvio> $query
     *
     * @return Builder<WhatsappEnvio>
     */
    public function scopeRecordatoriosEnviados(Builder $query): Builder
    {
        return $query
            ->whereIn('motivo', MotivoEnvio::recordatorios())
            ->whereIn('whatsapp_envios.estado', EstadoEnvio::salieron());
    }
}
