<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Support\Formato;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Los ocho indicadores de Métricas, como en el sistema de referencia.
 * "Por cobrar" y "Vencido" son a hoy; el resto, del periodo.
 */
class ResumenMetricasWidget extends StatsOverviewWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    /** @var int|array<string, ?int>|null */
    protected int|array|null $columns = 4;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $m = $this->indicadores()->metricas();
        $dias = $m['dias_para_pagar'];

        return [
            Stat::make('Vendido', Formato::lempiras($m['vendido']['monto']))
                ->description(Formato::cantidad($m['vendido']['cantidad'], 'paquete creado', 'paquetes creados'))
                ->icon(Heroicon::OutlinedCube)
                ->extraAttributes(['class' => 'paq-tono paq-tono-gray']),
            Stat::make('Cobrado', Formato::lempiras($m['cobrado']['monto']))
                ->description(Formato::cantidad($m['cobrado']['cantidad'], 'paquete pagado', 'paquetes pagados'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->extraAttributes(['class' => 'paq-tono paq-tono-success']),
            Stat::make('Por cobrar', Formato::lempiras($m['por_cobrar']['monto']))
                ->description('deuda pendiente actual')
                ->icon(Heroicon::OutlinedWallet)
                ->color('warning')
                ->extraAttributes(['class' => 'paq-tono paq-tono-warning']),
            Stat::make('Vencido', Formato::lempiras($m['vencido']['monto']))
                ->description(Formato::cantidad($m['vencido']['cantidad'], 'paquete vencido', 'paquetes vencidos'))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger')
                ->extraAttributes(['class' => 'paq-tono paq-tono-danger']),
            Stat::make('Ticket promedio', Formato::lempiras($m['ticket_promedio']))
                ->description('por paquete creado')
                ->icon(Heroicon::OutlinedReceiptPercent),
            Stat::make('Tasa de cobro', Formato::porcentaje($m['tasa_cobro']))
                ->description('cobrado / vendido del período')
                ->icon(Heroicon::OutlinedChartBar)
                ->color('info')
                ->extraAttributes(['class' => 'paq-tono paq-tono-info']),
            Stat::make('Días para pagar', $dias !== null ? number_format($dias, 1).' d' : '—')
                ->description('desde la creación del paquete')
                ->icon(Heroicon::OutlinedClock),
            Stat::make('Abandonados', Formato::entero($m['abandonados']['cantidad']))
                ->description(Formato::lempirasCorto($m['abandonados']['monto']).' no cobrados')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->extraAttributes(['class' => 'paq-tono paq-tono-neutral']),
        ];
    }
}
