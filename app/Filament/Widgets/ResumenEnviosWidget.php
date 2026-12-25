<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EstadoEjecucion;
use App\Enums\EstadoEnvio;
use App\Filament\Resources\WhatsappEnvios\WhatsappEnvioResource;
use App\Models\WhatsappEjecucion;
use App\Support\Formato;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Encabezado de Envíos: últimos 7 días y la última corrida automática.
 */
class ResumenEnviosWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    /** @var int|array<string, ?int>|null */
    protected int|array|null $columns = ['default' => 2, 'lg' => 4];

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $semana = now()->subDays(7);

        $enviados = fn () => WhatsappEnvioResource::enviosVisibles()->whereIn('estado', EstadoEnvio::salieron());

        $fallidos = WhatsappEnvioResource::enviosVisibles()->fallidos()->where('created_at', '>=', $semana)->count();
        $automaticos = $enviados()->automaticos()->where('created_at', '>=', $semana)->count();

        return [
            Stat::make('Enviados (7 días)', Formato::entero($enviados()->where('created_at', '>=', $semana)->count()))
                ->description(Formato::entero($enviados()->where('created_at', '>=', now()->subDays(30))->count()).' en 30 días')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->extraAttributes(['class' => 'paq-tono paq-tono-success']),
            Stat::make('Fallidos (7 días)', Formato::entero($fallidos))
                ->description($fallidos > 0 ? 'Ver fallidos' : 'Sin errores')
                ->icon(Heroicon::OutlinedExclamationCircle)
                ->color($fallidos > 0 ? 'danger' : 'gray')
                ->url($fallidos > 0 ? WhatsappEnvioResource::getUrl('index', ['tab' => 'fallidos']) : null)
                ->extraAttributes(['class' => 'paq-tono paq-tono-'.($fallidos > 0 ? 'danger' : 'gray')]),
            Stat::make('Automáticos (7 días)', Formato::entero($automaticos))
                ->description('sin que nadie los mande')
                ->icon(Heroicon::OutlinedBolt)
                ->color('info')
                ->extraAttributes(['class' => 'paq-tono paq-tono-info']),
            $this->ultimaEjecucion(),
        ];
    }

    private function ultimaEjecucion(): Stat
    {
        $ejecucion = WhatsappEjecucion::query()->latest('fecha')->first();

        if ($ejecucion === null) {
            return Stat::make('Último recordatorio diario', '—')
                ->description('Todavía no se ha ejecutado')
                ->icon(Heroicon::OutlinedClock);
        }

        // Cada quien ve los números de sus propios paquetes
        $deLaCorrida = fn () => WhatsappEnvioResource::enviosVisibles()->where('ejecucion_id', $ejecucion->getKey());

        $detalle = Formato::cantidad($deLaCorrida()->whereIn('estado', EstadoEnvio::salieron())->count(), 'enviado', 'enviados')
            .' · '.Formato::cantidad($deLaCorrida()->fallidos()->count(), 'fallido', 'fallidos');

        return Stat::make('Último recordatorio diario', Formato::fechaCorta($ejecucion->fecha).', '.$ejecucion->iniciada_at->format('h:i a'))
            ->description($ejecucion->estado === EstadoEjecucion::Completada
                ? $detalle
                : $ejecucion->estado->getLabel().' · '.$detalle)
            ->icon(Heroicon::OutlinedClock)
            ->color($ejecucion->estado === EstadoEjecucion::Fallida ? 'danger' : 'gray');
    }
}
