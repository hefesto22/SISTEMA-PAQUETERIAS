<?php

declare(strict_types=1);

namespace App\Models;

use App\WhatsApp\VariablesDePlantilla;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Texto de un mensaje de WhatsApp, con variables como {{cliente.nombre}}.
 *
 * @property string $clave
 * @property string $nombre
 * @property string $cuerpo
 * @property bool $activa
 */
class WhatsappPlantilla extends Model
{
    use LogsActivity;

    public const PAQUETE_LISTO = 'paquete_listo';

    public const PAQUETE_PAGADO = 'paquete_pagado';

    public const RECORDATORIO_PAGO = 'recordatorio_pago';

    protected $table = 'whatsapp_plantillas';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'cuerpo', 'activa'];

    /** @var array<string, mixed> */
    protected $attributes = ['activa' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function mensajePara(Paquete $paquete): string
    {
        return VariablesDePlantilla::reemplazar($this->cuerpo, $paquete);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'cuerpo', 'activa'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => "Plantilla de WhatsApp {$eventName}");
    }

    /**
     * @param Builder<WhatsappPlantilla> $query
     *
     * @return Builder<WhatsappPlantilla>
     */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activa', true);
    }
}
