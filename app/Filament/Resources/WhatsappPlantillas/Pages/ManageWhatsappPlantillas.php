<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappPlantillas\Pages;

use App\Filament\Resources\WhatsappPlantillas\WhatsappPlantillaResource;
use App\Services\AvisosWhatsApp;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\Meta\PlantillasDeMeta;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ManageWhatsappPlantillas extends ManageRecords
{
    protected static string $resource = WhatsappPlantillaResource::class;

    public function getSubheading(): string
    {
        return app(AvisosWhatsApp::class)->esSimulado()
            ? 'Los textos que reciben los clientes por WhatsApp.'
            : 'Una plantilla nueva o cambiada no se envía hasta que Meta la apruebe.';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->sincronizar(),
            CreateAction::make()
                ->label('Nueva plantilla')
                ->icon(Heroicon::OutlinedPlus)
                ->modalWidth('xl'),
        ];
    }

    private function sincronizar(): Action
    {
        return Action::make('sincronizar')
            ->label('Actualizar con Meta')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (): bool => ! app(AvisosWhatsApp::class)->esSimulado())
            ->requiresConfirmation()
            ->modalDescription('Manda a revisión las plantillas nuevas o cambiadas y trae el estado de las demás. Mientras Meta revisa un cambio, esa plantilla no se envía.')
            ->modalSubmitActionLabel('Actualizar')
            ->action(function (): void {
                try {
                    $resultado = app(PlantillasDeMeta::class)->sincronizar();
                } catch (Throwable $e) {
                    if (! $e instanceof MensajeRechazadoException) {
                        report($e);
                    }

                    Notification::make()
                        ->danger()
                        ->title('No se pudo actualizar')
                        ->body($e instanceof MensajeRechazadoException ? $e->getMessage() : 'Meta no respondió. Intenta de nuevo en unos minutos.')
                        ->send();

                    return;
                }

                foreach ($resultado['problemas'] as $plantilla => $problema) {
                    Notification::make()->danger()->title($plantilla)->body($problema)->persistent()->send();
                }

                Notification::make()
                    ->success()
                    ->title('Plantillas al día con Meta')
                    ->body($resultado['enviadas'] === [] ? null : 'En revisión: '.implode(', ', $resultado['enviadas']).'.')
                    ->send();
            });
    }
}
