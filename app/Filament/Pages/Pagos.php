<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Periodo;
use App\Filament\Pages\Concerns\FiltrosDePeriodo;
use App\Filament\Widgets\DeudaClientesWidget;
use App\Filament\Widgets\ResumenPagosWidget;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Pagos: clientes con paquetes pendientes de cobro, como en el sistema de
 * referencia (abre en "Todo").
 */
class Pagos extends Dashboard
{
    use FiltrosDePeriodo;

    protected static string $routePath = 'pagos';

    protected static ?string $title = 'Pagos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?int $navigationSort = 4;

    public function getSubheading(): string
    {
        return 'Clientes con paquetes pendientes de cobro.';
    }

    public function getWidgets(): array
    {
        return [
            ResumenPagosWidget::class,
            DeudaClientesWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    protected function periodoPredeterminado(): Periodo
    {
        return Periodo::Todo;
    }
}
