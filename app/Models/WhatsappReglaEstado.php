<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoPaquete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Qué plantilla se manda cuando un paquete llega a un estado.
 *
 * @property EstadoPaquete $estado
 * @property bool $activa
 * @property int|null $plantilla_id
 * @property-read WhatsappPlantilla|null $plantilla
 */
class WhatsappReglaEstado extends Model
{
    protected $table = 'whatsapp_reglas_estado';

    /** @var list<string> */
    protected $fillable = ['estado', 'activa', 'plantilla_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoPaquete::class,
            'activa' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<WhatsappPlantilla, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(WhatsappPlantilla::class, 'plantilla_id');
    }
}
