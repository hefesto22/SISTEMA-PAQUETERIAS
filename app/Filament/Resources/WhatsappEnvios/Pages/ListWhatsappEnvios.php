<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappEnvios\Pages;

use App\Filament\Resources\WhatsappEnvios\WhatsappEnvioResource;
use App\Filament\Widgets\ResumenEnviosWidget;
use App\Services\AvisosWhatsApp;
use App\Support\Formato;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListWhatsappEnvios extends ListRecords
{
    protected static string $resource = WhatsappEnvioResource::class;

    public function getSubheading(): string
    {
        return app(AvisosWhatsApp::class)->esSimulado()
            ? 'Modo de prueba: WhatsApp no está conectado y ningún mensaje le llega a los clientes.'
            : 'Mensajes de WhatsApp enviados a los clientes.';
    }

    protected function getHeaderWidgets(): array
    {
        return [ResumenEnviosWidget::class];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $fallidos = WhatsappEnvioResource::enviosVisibles()
            ->fallidos()
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        return [
            'todos'    => Tab::make('Todos'),
            'fallidos' => Tab::make('Fallidos')
                ->badge($fallidos > 0 ? Formato::entero($fallidos) : null)
                ->badgeColor('danger')
                ->badgeTooltip('En los últimos 7 días')
                ->modifyQueryUsing(fn ($query) => $query->fallidos()),
            'automaticos' => Tab::make('Automáticos')
                ->modifyQueryUsing(fn ($query) => $query->automaticos()),
            'manuales' => Tab::make('Manuales')
                ->modifyQueryUsing(fn ($query) => $query->manuales()),
        ];
    }
}
