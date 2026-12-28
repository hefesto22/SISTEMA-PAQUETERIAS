<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Actions;

use App\Domain\Exceptions\TransicionEstadoInvalidaException;
use App\Enums\EstadoPaquete;
use App\Models\Paquete;
use App\Models\User;
use App\Services\AvisosWhatsApp;
use App\Support\FichaPaquete;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * "Cambiar estado del paquete", como en el sistema de referencia: muestra
 * los otros tres estados y deshabilita (con el motivo) el que no se permite.
 * Uno a uno desde la fila o la ficha, o en lote al seleccionar varios.
 */
final class CambiarEstadoAction
{
    public static function make(string $nombre = 'cambiarEstado'): Action
    {
        return Action::make($nombre)
            ->label('Cambiar estado')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->tooltip('Cambiar estado')
            ->visible(fn (Paquete $record): bool => self::usuario()->can('update', $record))
            ->modalHeading('Cambiar estado del paquete')
            ->modalDescription(fn (Paquete $record): string => "Estado actual: {$record->estado->getLabel()}")
            ->modalWidth('md')
            ->modalSubmitActionLabel('Confirmar cambio')
            ->schema([
                Radio::make('estado')
                    ->hiddenLabel()
                    ->options(fn (Paquete $record): array => EstadoPaquete::opciones($record->estado->otrosEstados()))
                    ->descriptions(fn (Paquete $record): array => self::descripciones($record->estado))
                    ->disableOptionWhen(fn (string $value, Paquete $record): bool => ! $record->estado->puedeCambiarA(
                        EstadoPaquete::from($value),
                        self::usuario()->esSuperAdmin(),
                    ))
                    ->required(),
                self::campoNota(),
            ])
            ->action(function (Paquete $record, array $data): void {
                self::cambiar($record, EstadoPaquete::from((string) $data['estado']), self::nota($data));
            });
    }

    /**
     * El siguiente paso de un paquete en un solo toque: registrar el pago si
     * está pendiente, o marcarlo como despachado si ya se pagó.
     */
    public static function avanzar(): Action
    {
        return Action::make('avanzar')
            ->label(fn (Paquete $record): string => $record->estado === EstadoPaquete::Pagado ? 'Marcar como despachado' : 'Registrar pago')
            ->icon(fn (Paquete $record): Heroicon => $record->estado === EstadoPaquete::Pagado ? Heroicon::OutlinedTruck : Heroicon::OutlinedBanknotes)
            ->visible(fn (Paquete $record): bool => $record->estado->siguiente() !== null
                && ! $record->trashed()
                && self::usuario()->can('update', $record))
            ->modalHeading(fn (Paquete $record): string => $record->estado === EstadoPaquete::Pagado
                ? "Despachar {$record->codigo}"
                : "Registrar el pago de {$record->codigo}")
            ->modalDescription(fn (Paquete $record): string => self::resumenDelPaso($record))
            ->modalWidth('md')
            ->modalSubmitActionLabel(fn (Paquete $record): string => $record->estado === EstadoPaquete::Pagado ? 'Marcar como despachado' : 'Registrar pago')
            ->schema([self::campoNota()])
            ->action(function (Paquete $record, array $data): void {
                $siguiente = $record->estado->siguiente();

                if ($siguiente !== null) {
                    self::cambiar($record, $siguiente, self::nota($data));
                }
            });
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('cambiarEstadoEnLote')
            ->label('Cambiar estado')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading('Cambiar estado de los paquetes seleccionados')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Confirmar cambio')
            ->schema([
                Radio::make('estado')
                    ->label('Nuevo estado')
                    ->options(EstadoPaquete::class)
                    ->required(),
                Textarea::make('nota')
                    ->label('Nota (opcional)')
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->action(function (Collection $records, array $data): void {
                $nuevo = EstadoPaquete::from((string) $data['estado']);
                $nota = self::nota($data);
                $usuario = self::usuario();
                $actualizados = 0;
                $omitidos = 0;

                foreach ($records as $record) {
                    if (! $record instanceof Paquete
                        || ! $record->estado->puedeCambiarA($nuevo, $usuario->esSuperAdmin())
                        || ! $usuario->can('update', $record)) {
                        $omitidos++;

                        continue;
                    }

                    $record->cambiarEstado($nuevo, $nota);
                    $actualizados++;
                }

                Notification::make()
                    ->success()
                    ->title("{$actualizados} paquete(s) pasaron a {$nuevo->getLabel()}")
                    ->body($omitidos > 0
                        ? "{$omitidos} se omitieron porque ya estaban en ese estado o no se permite el cambio."
                        : null)
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function cambiar(Paquete $paquete, EstadoPaquete $nuevo, ?string $nota): void
    {
        try {
            $paquete->cambiarEstado($nuevo, $nota);
        } catch (TransicionEstadoInvalidaException $e) {
            Notification::make()
                ->danger()
                ->title('No se pudo cambiar el estado')
                ->body($e->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title("{$paquete->codigo} ahora está {$paquete->estado->getLabel()}")
            ->send();
    }

    /**
     * Qué se cobra (o se entrega), a quién, y si le va a llegar un mensaje.
     */
    private static function resumenDelPaso(Paquete $paquete): string
    {
        $cliente = (new FichaPaquete($paquete))->cliente()->nombre ?? 'el cliente';
        $siguiente = $paquete->estado->siguiente();
        $avisa = $siguiente !== null && app(AvisosWhatsApp::class)->plantillaAlPasarA($siguiente) !== null;

        $resumen = $paquete->estado === EstadoPaquete::Pagado
            ? Formato::cantidad($paquete->cantidad_prendas, 'prenda', 'prendas')." de {$cliente}."
            : Formato::lempiras($paquete->precio)." de {$cliente}.";

        return $avisa ? "{$resumen} Se le avisa por WhatsApp." : $resumen;
    }

    private static function campoNota(): Textarea
    {
        return Textarea::make('nota')
            ->label('Nota (opcional)')
            ->placeholder('Ej.: pagó por transferencia, se fue con Cargo Expreso…')
            ->rows(2)
            ->maxLength(500);
    }

    /**
     * Descripción de cada estado, o el motivo por el que no se permite.
     *
     * @return array<string, string>
     */
    private static function descripciones(EstadoPaquete $actual): array
    {
        $esSuperAdmin = self::usuario()->esSuperAdmin();
        $descripciones = [];

        foreach ($actual->otrosEstados() as $estado) {
            $descripciones[$estado->value] = $actual->motivoNoPermitido($estado, $esSuperAdmin) ?? $estado->getDescription();
        }

        return $descripciones;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function nota(array $data): ?string
    {
        $nota = $data['nota'] ?? null;

        return is_string($nota) && trim($nota) !== '' ? trim($nota) : null;
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
