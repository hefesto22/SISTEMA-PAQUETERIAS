<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\WhatsappPlantilla;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\Meta\PlantillasDeMeta;
use Illuminate\Console\Command;

final class SincronizarPlantillasWhatsApp extends Command
{
    protected $signature = 'whatsapp:plantillas';

    protected $description = 'Manda a revisión de Meta las plantillas nuevas o cambiadas y trae su estado';

    public function handle(PlantillasDeMeta $plantillas): int
    {
        try {
            $resultado = $plantillas->sincronizar();
        } catch (MensajeRechazadoException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Plantilla', 'En Meta', 'Detalle'], WhatsappPlantilla::query()->activas()->orderBy('id')->get()
            ->map(fn (WhatsappPlantilla $plantilla): array => [
                $plantilla->nombre,
                $plantilla->meta_estado?->getLabel() ?? 'Sin enviar',
                $resultado['problemas'][$plantilla->nombre] ?? $plantilla->meta_motivo ?? '',
            ])
            ->all());

        return $resultado['problemas'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
