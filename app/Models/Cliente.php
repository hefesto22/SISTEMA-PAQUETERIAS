<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoPaquete;
use App\Traits\HasAuditFields;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Cliente de la tienda. Muchos llegan por WhatsApp con el nombre tal cual
 * lo tienen en su perfil, por eso se buscan por nombre o por teléfono.
 */
class Cliente extends Model
{
    use HasAuditFields;

    /** @use HasFactory<ClienteFactory> */
    use HasFactory;

    use LogsActivity;
    use SoftDeletes;

    protected $table = 'clientes';

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'email',
        'vendedor_id',
        'notas',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    /**
     * @return HasMany<ClienteTelefono, $this>
     */
    public function telefonos(): HasMany
    {
        return $this->hasMany(ClienteTelefono::class);
    }

    /**
     * El marcado como principal; si ninguno lo está, el primero registrado.
     *
     * @return HasOne<ClienteTelefono, $this>
     */
    public function telefonoPrincipal(): HasOne
    {
        return $this->hasOne(ClienteTelefono::class)
            ->orderByDesc('es_principal')
            ->orderBy('id');
    }

    /**
     * @return HasMany<ClienteDireccion, $this>
     */
    public function direcciones(): HasMany
    {
        return $this->hasMany(ClienteDireccion::class);
    }

    /**
     * @return HasMany<Paquete, $this>
     */
    public function paquetes(): HasMany
    {
        return $this->hasMany(Paquete::class);
    }

    /**
     * Configuración de Activity Log — solo cambios significativos.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'email', 'vendedor_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => "Cliente {$eventName}");
    }

    /**
     * Un vendedor solo ve sus clientes; administración ve todos.
     */
    public function esVisiblePara(User $usuario): bool
    {
        return ! $usuario->veSoloLoSuyo() || $this->vendedor_id === $usuario->id;
    }

    /**
     * Suma de los paquetes que el cliente todavía no ha pagado.
     */
    public function deudaPendiente(): float
    {
        return (float) $this->paquetes()
            ->where('estado', EstadoPaquete::Pendiente)
            ->sum('precio');
    }

    // ─── Scopes ───────────────────────────────────────────────

    /**
     * @param Builder<Cliente> $query
     *
     * @return Builder<Cliente>
     */
    public function scopeVisiblePara(Builder $query, User $usuario): Builder
    {
        if (! $usuario->veSoloLoSuyo()) {
            return $query;
        }

        return $query->where('vendedor_id', $usuario->id);
    }

    /**
     * Busca por nombre o por cualquiera de sus teléfonos
     * (acepta "9487-2194", "+504 9487 2194", etc.).
     *
     * @param Builder<Cliente> $query
     *
     * @return Builder<Cliente>
     */
    public function scopeBuscar(Builder $query, string $termino): Builder
    {
        $termino = trim($termino);
        $digitos = ClienteTelefono::normalizar($termino);

        return $query->where(function ($consulta) use ($termino, $digitos): void {
            $consulta->where('nombre', 'ilike', "%{$termino}%");

            if (strlen($digitos) >= 3) {
                $consulta->orWhereHas('telefonos', function ($telefonos) use ($digitos): void {
                    $telefonos->where('numero', 'like', "%{$digitos}%");
                });
            }
        });
    }
}
