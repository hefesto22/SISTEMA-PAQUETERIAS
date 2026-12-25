<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Support\Formato;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Tarjetas de Pagos: por cobrar y vencido de los paquetes del periodo.
 */
class ResumenPagosWidget extends StatsOverviewWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    /** @var int|array<string, ?int>|null */
    protected int|array|null $columns = 2;

    protected function periodoPredeterminado(): Periodo
    {
        return Periodo::Todo;
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $deuda = $this->indicadores()->deudaDelPeriodo();

        return [
            Stat::make('Por cobrar', Formato::lempiras($deuda['monto']))
                ->description(Formato::cantidad($deuda['cantidad'], 'paquete', 'paquetes').' · '.Formato::cantidad($deuda['clientes'], 'cliente', 'clientes'))
                ->icon(Heroicon::OutlinedWallet)
                ->color('warning')
                ->url(PaqueteResource::getUrl('index', ['tab' => 'pendiente']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-warning']),
            Stat::make('Vencido', Formato::lempiras($deuda['vencido_monto']))
                ->description(Formato::cantidad($deuda['vencido_cantidad'], 'paquete', 'paquetes'))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger')
                ->url(PaqueteResource::getUrl('index', ['tab' => 'vencidos']))
                ->extraAttributes(['class' => 'paq-tono paq-tono-danger']),
        ];
    }
}
