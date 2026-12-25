<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditPaquete extends EditRecord
{
    protected static string $resource = PaqueteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->label('Archivar')
                ->modalHeading('Archivar paquete')
                ->successNotificationTitle('Paquete archivado'),
        ];
    }

    /**
     * Un vendedor no puede pasar el paquete a otra persona.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        if ($usuario->veSoloLoSuyo()) {
            $data['vendedor_id'] = $usuario->id;
            unset($data['cliente_id']);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return PaqueteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
