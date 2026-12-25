<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Filament\Resources\Paquetes\Actions\CambiarEstadoAction;
use App\Filament\Resources\Paquetes\Actions\RecordatorioAction;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Paquete;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewPaquete extends ViewRecord
{
    protected static string $resource = PaqueteResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var Paquete $paquete */
        $paquete = $this->getRecord();

        return (string) $paquete->codigo;
    }

    protected function getHeaderActions(): array
    {
        return [
            RecordatorioAction::make()
                ->tooltip(null),
            CambiarEstadoAction::make()
                ->color('primary')
                ->tooltip(null),
            ActionGroup::make([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Archivar')
                    ->modalHeading('Archivar paquete')
                    ->successNotificationTitle('Paquete archivado'),
                RestoreAction::make(),
            ]),
        ];
    }
}
