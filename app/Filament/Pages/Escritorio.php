<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\FiltrosDePeriodo;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Widgets\PaquetesVencidosWidget;
use App\Filament\Widgets\ResumenPaquetesWidget;
use App\Filament\Widgets\TopClientesWidget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Inicio, como en el sistema de referencia: periodo y vendedor arriba,
 * las tarjetas de la operación, la franja de vencidos y el top 10.
 */
class Escritorio extends Dashboard
{
    use FiltrosDePeriodo;

    protected static ?string $title = 'Inicio';

    protected static ?string $navigationLabel = 'Inicio';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Home;

    public function getSubheading(): string
    {
        $nombre = strtok($this->usuarioActual()->name, ' ') ?: $this->usuarioActual()->name;

        $resumen = $this->usuarioActual()->veSoloLoSuyo() ? 'Resumen de tus ventas' : 'Resumen global de la operación';

        return "Hola, {$nombre} · {$resumen} ({$this->indicadores()->descripcionPeriodo()})";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verVencidos')
                ->label('Ver vencidos')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('gray')
                ->url(fn (): string => PaqueteResource::urlDePestana('vencidos')),
            Action::make('invitarUsuario')
                ->label('Invitar usuario')
                ->icon(Heroicon::OutlinedUserPlus)
                ->url(fn (): string => UserResource::getUrl('create'))
                ->visible(fn (): bool => UserResource::canCreate()),
        ];
    }

    public function getWidgets(): array
    {
        return [
            ResumenPaquetesWidget::class,
            PaquetesVencidosWidget::class,
            TopClientesWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
