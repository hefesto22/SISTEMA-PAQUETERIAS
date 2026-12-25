<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Actions;

use App\Models\ClienteTelefono;
use App\Models\User;
use App\Services\AvisosWhatsApp;
use App\Services\NumerosWhatsApp;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * "Conectar WhatsApp" y "Desconectar" de un usuario. Cada quien maneja su
 * propio número; administración, el de cualquiera.
 */
final class ConexionWhatsAppAction
{
    public static function conectar(): Action
    {
        return Action::make('conectarWhatsApp')
            ->label('Conectar WhatsApp')
            ->icon(Heroicon::OutlinedLink)
            ->visible(fn (User $record): bool => self::puedeManejar($record) && ! self::estaConectado($record))
            ->modalHeading(fn (User $record): string => "Conectar el WhatsApp de {$record->name}")
            ->modalDescription(fn (): string => self::enPrueba()
                ? 'Modo de prueba: solo se registra el número, para ver el recorrido. Todavía no se conecta con WhatsApp ni sale ningún mensaje.'
                : 'Los avisos de sus paquetes van a salir desde este número.')
            ->modalWidth('md')
            ->modalSubmitActionLabel(fn (): string => self::enPrueba() ? 'Conectar (modo de prueba)' : 'Conectar')
            ->fillForm(fn (User $record): array => ['telefono' => $record->whatsapp->telefono ?? $record->phone])
            ->schema([
                TextInput::make('telefono')
                    ->label('Número de WhatsApp')
                    ->tel()
                    ->placeholder('9999-9999')
                    ->required()
                    ->maxLength(20)
                    ->rule(fn (User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $telefono = is_string($value) ? $value : '';

                        if (! ClienteTelefono::sirveParaWhatsApp($telefono)) {
                            $fail('Escribe un número válido, de 8 dígitos o con código de país.');
                        } elseif (self::numeros()->estaOcupado($telefono, $record)) {
                            $fail('Ese número ya está conectado en otro usuario.');
                        }
                    }),
            ])
            ->action(function (User $record, array $data): void {
                $numero = self::numeros()->conectar($record, (string) $data['telefono']);
                $record->unsetRelation('whatsapp');

                Notification::make()
                    ->success()
                    ->title($numero->simulado ? 'Número registrado (modo de prueba)' : 'WhatsApp conectado')
                    ->body('Los avisos de sus paquetes quedan a nombre de '.ClienteTelefono::formatear($numero->telefono).'.')
                    ->send();
            });
    }

    public static function desconectar(): Action
    {
        return Action::make('desconectarWhatsApp')
            ->label('Desconectar')
            ->icon(Heroicon::OutlinedLinkSlash)
            ->color('gray')
            ->visible(fn (User $record): bool => self::puedeManejar($record) && self::estaConectado($record))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Desconectar el WhatsApp de {$record->name}")
            ->modalDescription('Los avisos de sus paquetes dejan de salir desde ese número. Se puede volver a conectar cuando quiera.')
            ->modalSubmitActionLabel('Desconectar')
            ->action(function (User $record): void {
                self::numeros()->desconectar($record);
                $record->unsetRelation('whatsapp');

                Notification::make()
                    ->success()
                    ->title('WhatsApp desconectado')
                    ->send();
            });
    }

    private static function puedeManejar(User $dueno): bool
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario->is($dueno) || $usuario->esAdministrador();
    }

    private static function estaConectado(User $usuario): bool
    {
        return $usuario->whatsapp?->estaConectado() ?? false;
    }

    private static function enPrueba(): bool
    {
        return app(AvisosWhatsApp::class)->esSimulado();
    }

    private static function numeros(): NumerosWhatsApp
    {
        return app(NumerosWhatsApp::class);
    }
}
