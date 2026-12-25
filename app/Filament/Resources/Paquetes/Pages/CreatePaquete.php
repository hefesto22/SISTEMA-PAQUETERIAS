<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePaquete extends CreateRecord
{
    protected static string $resource = PaqueteResource::class;

    /**
     * Un vendedor solo crea paquetes para sus clientes, y a su nombre.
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
            $cliente = Cliente::query()->find($data['cliente_id'] ?? null);

            abort_unless($cliente instanceof Cliente && $cliente->esVisiblePara($usuario), 403);

            $data['vendedor_id'] = $usuario->id;
        }

        return $data;
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var Paquete $paquete */
        $paquete = $this->getRecord();

        return Notification::make()
            ->success()
            ->title("Paquete {$paquete->codigo} creado")
            ->body('Vence el '.$paquete->vence_at?->format('d/m/Y').'.');
    }

    protected function getRedirectUrl(): string
    {
        return PaqueteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
