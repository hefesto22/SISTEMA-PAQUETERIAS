<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Actions;

use App\Models\Paquete;
use App\Models\User;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Editar los días de gracia de un paquete pendiente (el rayo de la lista
 * en el sistema de referencia). El vencimiento se recalcula solo.
 */
final class DiasGraciaAction
{
    public static function make(): Action
    {
        return Action::make('diasGracia')
            ->label('Días de gracia')
            ->icon(Heroicon::OutlinedBolt)
            ->color('gray')
            ->tooltip('Editar días de gracia')
            ->visible(fn (Paquete $record): bool => $record->puedeEditarGracia()
                && self::usuario()->can('update', $record))
            ->modalHeading(fn (Paquete $record): string => "Días de gracia de {$record->codigo}")
            ->modalDescription(fn (Paquete $record): string => 'Hoy vence el '.Formato::fechaLarga($record->vence_at).'.')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Guardar')
            ->fillForm(fn (Paquete $record): array => ['dias_gracia' => $record->dias_gracia])
            ->schema([
                TextInput::make('dias_gracia')
                    ->label('Días de gracia')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(365)
                    ->suffix('días')
                    ->required()
                    ->helperText('Días adicionales antes de que el paquete se considere vencido (base: '.Paquete::diasBaseVencimiento().' días).'),
            ])
            ->action(function (Paquete $record, array $data): void {
                $record->update(['dias_gracia' => (int) $data['dias_gracia']]);

                Notification::make()
                    ->success()
                    ->title('Días de gracia actualizados')
                    ->body("{$record->codigo} ahora vence el ".Formato::fechaLarga($record->vence_at).'.')
                    ->send();
            });
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
