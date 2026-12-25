<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoEjecucion;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una corrida del recordatorio diario. La fecha es única: aunque el
 * programador se dispare varias veces, hay una sola por día.
 *
 * @property EstadoEjecucion $estado
 * @property int $omitidos
 * @property string|null $error
 * @property CarbonInterface $fecha
 * @property CarbonInterface $iniciada_at
 * @property CarbonInterface|null $terminada_at
 */
class WhatsappEjecucion extends Model
{
    protected $table = 'whatsapp_ejecuciones';

    /** @var list<string> */
    protected $fillable = ['fecha', 'estado', 'omitidos', 'error', 'iniciada_at', 'terminada_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha'        => 'date:Y-m-d',
            'estado'       => EstadoEjecucion::class,
            'omitidos'     => 'integer',
            'iniciada_at'  => 'datetime',
            'terminada_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<WhatsappEnvio, $this>
     */
    public function envios(): HasMany
    {
        return $this->hasMany(WhatsappEnvio::class, 'ejecucion_id');
    }
}
