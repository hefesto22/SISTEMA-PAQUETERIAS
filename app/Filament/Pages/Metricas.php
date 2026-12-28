<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\FiltrosDePeriodo;
use App\Filament\Widgets\DeudaAntiguedadChart;
use App\Filament\Widgets\EvolucionVentasChart;
use App\Filament\Widgets\PaquetesPorEstadoChart;
use App\Filament\Widgets\RankingVendedoresWidget;
use App\Filament\Widgets\ResumenMetricasWidget;
use App\Filament\Widgets\ResumenRecordatoriosWidget;
use App\Filament\Widgets\TopClientesWidget;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Métricas: indicadores de ventas, cobranza y deuda del negocio, como en el
 * sistema de referencia.
 */
class Metricas extends Dashboard
{
    use FiltrosDePeriodo;

    protected static string $routePath = 'metricas';

    protected static ?string $title = 'Métricas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 6;

    public function getSubheading(): string
    {
        $resumen = $this->usuarioActual()->veSoloLoSuyo()
            ? 'Tus ventas, tus cobros y lo que te deben'
            : 'Indicadores de ventas, cobranza y deuda del negocio';

        return "{$resumen} · {$this->indicadores()->descripcionPeriodo()}";
    }

    public function getWidgets(): array
    {
        return [
            ResumenMetricasWidget::class,
            EvolucionVentasChart::class,
            DeudaAntiguedadChart::class,
            PaquetesPorEstadoChart::class,
            RankingVendedoresWidget::class,
            TopClientesWidget::class,
            ResumenRecordatoriosWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2];
    }
}
