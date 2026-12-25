<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuración del recordatorio diario de vencimiento. Una sola fila,
 * siempre por WhatsappAjuste::actual().
 *
 * @property bool $vencimiento_activo
 * @property int|null $vencimiento_plantilla_id
 * @property string $vencimiento_hora
 * @property list<int> $vencimiento_dias
 * @property-read WhatsappPlantilla|null $plantilla
 */
class WhatsappAjuste extends Model
{
    /** Días que se pueden elegir, respecto a la fecha de vencimiento. */
    public const DIAS = [
        -2 => '2 días antes',
        -1 => '1 día antes',
        0  => 'El día que vence',
        1  => '1 día después',
        2  => '2 días después',
    ];

    /** Si el servidor estuvo caído a la hora fijada, todavía se manda dentro de este margen. */
    private const HORAS_DE_MARGEN = 3;

    protected $table = 'whatsapp_ajustes';

    /** @var list<string> */
    protected $fillable = [
        'vencimiento_activo',
        'vencimiento_plantilla_id',
        'vencimiento_hora',
        'vencimiento_dias',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'vencimiento_activo' => false,
        'vencimiento_hora'   => '09:00',
        'vencimiento_dias'   => '[-2,-1,0,1,2]',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vencimiento_activo' => 'boolean',
            'vencimiento_dias'   => 'array',
        ];
    }

    public static function actual(): self
    {
        return self::query()->oldest('id')->first() ?? new self;
    }

    /**
     * @return BelongsTo<WhatsappPlantilla, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(WhatsappPlantilla::class, 'vencimiento_plantilla_id');
    }

    /**
     * Ya es la hora configurada y no ha pasado demasiado: nadie recibe un
     * recordatorio de madrugada porque el servidor volvió tarde.
     */
    public function tocaEnviar(CarbonImmutable $ahora): bool
    {
        if (! $this->vencimiento_activo) {
            return false;
        }

        $hora = $ahora->setTimeFromTimeString($this->vencimiento_hora);

        return $ahora->betweenIncluded($hora, $hora->addHours(self::HORAS_DE_MARGEN));
    }

    /**
     * Fechas de vencimiento a las que hoy les toca recordatorio.
     *
     * @return list<string>
     */
    public function fechasDeVencimiento(CarbonImmutable $hoy): array
    {
        return array_values(array_map(
            fn (int|string $dias): string => $hoy->subDays((int) $dias)->toDateString(),
            $this->vencimiento_dias,
        ));
    }
}
