<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoPaquete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio de estado de un paquete. Solo se inserta, nunca se edita.
 *
 * @property EstadoPaquete|null $estado_anterior
 * @property EstadoPaquete $estado_nuevo
 */
class PaqueteMovimiento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'paquete_movimientos';

    /** @var list<string> */
    protected $fillable = [
        'paquete_id',
        'estado_anterior',
        'estado_nuevo',
        'nota',
        'user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoPaquete::class,
            'estado_nuevo'    => EstadoPaquete::class,
        ];
    }

    /**
     * @return BelongsTo<Paquete, $this>
     */
    public function paquete(): BelongsTo
    {
        return $this->belongsTo(Paquete::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
