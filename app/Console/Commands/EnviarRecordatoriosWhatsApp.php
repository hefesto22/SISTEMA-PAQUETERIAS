<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstadoEjecucion;
use App\Enums\EstadoPaquete;
use App\Models\Paquete;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappEjecucion;
use App\Services\AvisosWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Recordatorio diario de vencimiento. El programador lo llama cada minuto y
 * él decide si ya es la hora elegida en "Recordatorios automáticos"; así la
 * hora se cambia desde el panel sin tocar el servidor.
 */
final class EnviarRecordatoriosWhatsApp extends Command
{
    protected $signature = 'whatsapp:recordatorios {--ahora : No esperar a la hora configurada}';

    protected $description = 'Envía los recordatorios de pago de los paquetes por vencer o recién vencidos';

    public function handle(AvisosWhatsApp $avisos): int
    {
        $ajuste = WhatsappAjuste::actual();
        $ahora = CarbonImmutable::now();

        if (! $ajuste->vencimiento_activo || (! $this->option('ahora') && ! $ajuste->tocaEnviar($ahora))) {
            return self::SUCCESS;
        }

        $plantilla = $ajuste->plantilla;

        if ($plantilla === null || ! $plantilla->activa) {
            $this->warn('El recordatorio está activo pero no tiene una plantilla activa.');

            return self::SUCCESS;
        }

        $ejecucion = WhatsappEjecucion::query()->createOrFirst(
            ['fecha' => $ahora->toDateString()],
            ['estado' => EstadoEjecucion::EnCurso, 'iniciada_at' => $ahora],
        );

        // Una por día; solo se retoma si la anterior se cortó con un error
        // (lo que ya se había mandado no se repite)
        if (! $ejecucion->wasRecentlyCreated && $ejecucion->estado !== EstadoEjecucion::Fallida && ! $this->option('ahora')) {
            return self::SUCCESS;
        }

        $enviados = 0;
        $omitidos = 0;

        try {
            Paquete::query()
                ->where('estado', EstadoPaquete::Pendiente)
                ->whereIn('vence_at', $ajuste->fechasDeVencimiento($ahora->startOfDay()))
                ->with('vendedor')
                ->chunkById(200, function ($paquetes) use ($avisos, $plantilla, $ejecucion, &$enviados, &$omitidos): void {
                    foreach ($paquetes as $paquete) {
                        $avisos->porVencimiento($paquete, $plantilla, $ejecucion) !== null ? $enviados++ : $omitidos++;
                    }
                });
        } catch (Throwable $e) {
            report($e);

            $ejecucion->update([
                'estado'       => EstadoEjecucion::Fallida,
                'error'        => mb_substr($e->getMessage(), 0, 500),
                'terminada_at' => now(),
            ]);

            $this->error('El recordatorio se cortó con un error.');

            return self::FAILURE;
        }

        $ejecucion->update([
            'estado'       => EstadoEjecucion::Completada,
            'omitidos'     => $omitidos,
            'error'        => null,
            'terminada_at' => now(),
        ]);

        $this->info("Recordatorios: {$enviados} procesados, {$omitidos} omitidos.");

        return self::SUCCESS;
    }
}
