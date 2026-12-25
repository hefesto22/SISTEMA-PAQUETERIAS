<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Services\IndicadoresPaqueteria;
use App\Support\Formato;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Cuánto ayudan los recordatorios a cobrar.
 */
class ResumenRecordatoriosWidget extends StatsOverviewWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Recordatorios';

    /** @var int|array<string, ?int>|null */
    protected int|array|null $columns = 3;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $r = $this->indicadores()->recordatorios();

        return [
            Stat::make('Enviados', Formato::entero($r['enviados']))
                ->description('sobre '.Formato::cantidad($r['paquetes'], 'paquete', 'paquetes'))
                ->icon(Heroicon::OutlinedPaperAirplane),
            Stat::make('Recuperados', Formato::entero($r['recuperados']))
                ->description('pagaron en los '.IndicadoresPaqueteria::DIAS_RECUPERACION.' días siguientes')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->extraAttributes(['class' => 'paq-tono paq-tono-success']),
            Stat::make('Tasa de recuperación', $r['paquetes'] > 0 ? Formato::porcentaje($r['recuperados'] / $r['paquetes']) : '—')
                ->description('recuperados / paquetes con recordatorio')
                ->icon(Heroicon::OutlinedChartBar)
                ->color('info')
                ->extraAttributes(['class' => 'paq-tono paq-tono-info']),
        ];
    }
}
