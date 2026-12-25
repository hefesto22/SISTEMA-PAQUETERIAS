<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateCliente extends CreateRecord
{
    protected static string $resource = ClienteResource::class;

    /**
     * Si lo crea un vendedor, el cliente queda asignado a él.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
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
