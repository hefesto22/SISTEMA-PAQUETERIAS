<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoPlantillaMeta;
use App\WhatsApp\Meta\TextoMeta;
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
 * @property string|null $meta_id
 * @property EstadoPlantillaMeta|null $meta_estado
 * @property string|null $meta_cuerpo
 * @property string|null $meta_motivo
 */
class WhatsappPlantilla extends Model
{
    use LogsActivity;

    public const PAQUETE_LISTO = 'paquete_listo';

    public const PAQUETE_PAGADO = 'paquete_pagado';

    public const RECORDATORIO_PAGO = 'recordatorio_pago';

    protected $table = 'whatsapp_plantillas';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'cuerpo', 'activa', 'meta_id', 'meta_estado', 'meta_cuerpo', 'meta_motivo'];

    /** @var array<string, mixed> */
    protected $attributes = ['activa' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activa'      => 'boolean',
            'meta_estado' => EstadoPlantillaMeta::class,
        ];
    }

    public function mensajePara(Paquete $paquete): string
    {
        return VariablesDePlantilla::reemplazar($this->cuerpo, $paquete);
    }

    /**
     * @return array<string, string>
     */
    public function parametrosPara(Paquete $paquete): array
    {
        return VariablesDePlantilla::parametros($this->cuerpo, $paquete);
    }

    /**
     * El texto del panel ya no es el que Meta revisó.
     */
    public function cambioDesdeLaRevision(): bool
    {
        return $this->meta_cuerpo !== null && $this->meta_cuerpo !== TextoMeta::cuerpo($this->cuerpo);
    }

    public function estaAprobadaPorMeta(): bool
    {
        return $this->meta_estado === EstadoPlantillaMeta::Aprobada
            && $this->meta_cuerpo !== null
            && ! $this->cambioDesdeLaRevision();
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
