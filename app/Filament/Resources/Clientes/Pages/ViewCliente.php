<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Cliente;
use App\Models\ClienteTelefono;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewCliente extends ViewRecord
{
    protected static string $resource = ClienteResource::class;

    /**
     * Teléfono principal y, si falta, el aviso "Sin dirección" (como en la referencia).
     */
    public function getSubheading(): ?string
    {
        /** @var Cliente $cliente */
        $cliente = $this->getRecord();

        $partes = array_filter([
            $cliente->telefonoPrincipal !== null ? ClienteTelefono::formatear($cliente->telefonoPrincipal->numero) : null,
            $cliente->direcciones()->exists() ? null : 'Sin dirección',
        ]);

        return $partes !== [] ? implode(' · ', $partes) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nuevoPaquete')
                ->label('Nuevo paquete')
                ->icon(Heroicon::OutlinedPlus)
                ->url(fn (): string => PaqueteResource::getUrl('create', ['cliente_id' => $this->getRecord()->getKey()]))
                ->visible(fn (): bool => PaqueteResource::canCreate()),
            EditAction::make()
                ->label('Editar cliente')
                ->icon(Heroicon::OutlinedPencilSquare),
            ActionGroup::make([
                DeleteAction::make()
                    ->label('Archivar')
                    ->modalHeading('Archivar cliente')
                    ->successNotificationTitle('Cliente archivado'),
                RestoreAction::make(),
            ]),
        ];
    }
}
