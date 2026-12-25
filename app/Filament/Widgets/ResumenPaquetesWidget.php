<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Support\Formato;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Tarjetas de Inicio, como en el sistema de referencia. Cada una cuenta por
 * su propia fecha: total y pendiente por creación, cobrado por fecha de pago,
 * despachado por fecha de despacho y abandonado por la fecha en que se abandonó.
 */
class ResumenPaquetesWidget extends StatsOverviewWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    /** @var int|array<string, ?int>|null */
    protected int|array|null $columns = 5;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $inicio = $this->indicadores()->inicio();

        return [
            Stat::make('Total', Formato::entero($inicio['total']['cantidad']))
                ->description('sin abandonados')
                ->icon(Heroicon::OutlinedCube)
                ->url(PaqueteResource::getUrl('index'))
                ->extraAttributes(['class' => 'paq-tono paq-tono-gray']),
            Stat::make('Pendiente por cobrar', Formato::entero($inicio['pendiente']['cantidad']))
                ->description(Formato::lempiras($inicio['pendiente']['monto']))
                ->icon(Heroicon::OutlinedClock)
                ->color('warning')
                ->url(PaqueteResource::getUrl('index', ['tab' => 'pendiente']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-warning']),
            Stat::make('Cobrado', Formato::entero($inicio['cobrado']['cantidad']))
                ->description(Formato::lempiras($inicio['cobrado']['monto']))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->url(PaqueteResource::getUrl('index', ['tab' => 'pagado']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-success']),
            Stat::make('Despachado', Formato::entero($inicio['despachado']['cantidad']))
                ->description(Formato::lempiras($inicio['despachado']['monto']))
                ->icon(Heroicon::OutlinedTruck)
                ->color('info')
                ->url(PaqueteResource::getUrl('index', ['tab' => 'despachado']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-info']),
            Stat::make('Abandonado', Formato::entero($inicio['abandonado']['cantidad']))
                ->description('nadie reclamó')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->url(PaqueteResource::getUrl('index', ['tab' => 'abandonado']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-neutral']),
        ];
    }
}
