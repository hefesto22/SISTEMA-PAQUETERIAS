<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappPlantillas\Pages;

use App\Filament\Resources\WhatsappPlantillas\WhatsappPlantillaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageWhatsappPlantillas extends ManageRecords
{
    protected static string $resource = WhatsappPlantillaResource::class;

    public function getSubheading(): string
    {
        return 'Los textos que reciben los clientes por WhatsApp.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nueva plantilla')
                ->icon(Heroicon::OutlinedPlus)
                ->modalWidth('xl'),
        ];
    }
}
