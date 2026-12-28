<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Enums\EstadoPaquete;
use App\Filament\Resources\Paquetes\Actions\CambiarEstadoAction;
use App\Filament\Resources\Paquetes\Actions\RecordatorioAction;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Paquete;
use App\Services\AvisosWhatsApp;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class ViewPaquete extends ViewRecord
{
    protected static string $resource = PaqueteResource::class;

    /** La lista como estaba (pestaña y filtros), para volver a ella. */
    #[Locked]
    public string $volverA = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $lista = PaqueteResource::getUrl('index');
        $anterior = url()->previous();

        $this->volverA = strtok($anterior, '?') === $lista ? $anterior : $lista;
    }

    public function getTitle(): string|Htmlable
    {
        return $this->paquete()->codigo;
    }

    public function getHeader(): View
    {
        $acciones = collect($this->getCachedHeaderActions())
            ->filter(fn (Action|ActionGroup $accion): bool => $accion->isVisible());

        return view('filament.paquetes.encabezado', [
            'paquete' => $this->paquete(),
            'botones' => $acciones->whereInstanceOf(Action::class),
            'menu'    => $acciones->whereInstanceOf(ActionGroup::class)->first(),
        ]);
    }

    /**
     * El botón principal es siempre el paso que sigue; "Cambiar estado"
     * queda a la vista solo cuando no estorba al cobro.
     */
    protected function getHeaderActions(): array
    {
        $pendiente = fn (Paquete $record): bool => $record->estado === EstadoPaquete::Pendiente;

        return [
            RecordatorioAction::make()
                ->size(Size::Large)
                ->tooltip(null),
            CambiarEstadoAction::make()
                ->size(Size::Large)
                ->icon(null)
                ->tooltip(null)
                ->hidden($pendiente),
            CambiarEstadoAction::avanzar()
                ->size(Size::Large),
            ActionGroup::make([
                CambiarEstadoAction::make('cambiarAOtroEstado')
                    ->tooltip(null)
                    ->hidden(fn (Paquete $record): bool => ! $pendiente($record)),
                EditAction::make(),
                DeleteAction::make()
                    ->label('Archivar')
                    ->modalHeading('Archivar paquete')
                    ->successNotificationTitle('Paquete archivado'),
                RestoreAction::make(),
            ])
                ->label('Más opciones')
                ->size(Size::Large),
        ];
    }

    /**
     * "Reintentar" en un mensaje que no salió, sin tener que ir a Envíos.
     */
    public function reintentarEnvioAction(): Action
    {
        return Action::make('reintentarEnvio')
            ->label('Reintentar')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('info')
            ->link()
            ->visible(fn (): bool => ! $this->paquete()->trashed() && auth()->user()?->can('update', $this->paquete()) === true)
            ->requiresConfirmation()
            ->modalHeading('Reintentar el envío')
            ->modalDescription('Se manda de nuevo, con el texto vigente de la plantilla, al teléfono que el cliente tiene registrado ahora.')
            ->modalSubmitActionLabel('Reintentar')
            ->action(function (array $arguments): void {
                $envio = $this->paquete()->envios()->fallidos()->findOrFail($arguments['envio'] ?? null);

                RecordatorioAction::notificar(app(AvisosWhatsApp::class)->reintentar($envio));
            });
    }

    private function paquete(): Paquete
    {
        /** @var Paquete $paquete */
        $paquete = $this->getRecord();

        return $paquete;
    }
}
