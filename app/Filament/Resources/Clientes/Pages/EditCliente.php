<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditCliente extends EditRecord
{
    protected static string $resource = ClienteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Un vendedor no puede reasignar el cliente a otra persona.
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
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ClienteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
