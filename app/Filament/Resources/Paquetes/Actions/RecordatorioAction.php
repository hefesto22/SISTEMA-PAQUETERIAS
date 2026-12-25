<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Actions;

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPaquete;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Services\AvisosWhatsApp;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * "Enviar recordatorio" por WhatsApp de un paquete pendiente. Antes de
 * mandarlo muestra el mensaje exacto que va a recibir el cliente.
 */
final class RecordatorioAction
{
    public static function make(): Action
    {
        return Action::make('recordatorio')
            ->label('Enviar recordatorio')
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->color('gray')
            ->tooltip('Enviar recordatorio')
            ->visible(fn (Paquete $record): bool => $record->estado === EstadoPaquete::Pendiente
                && ! $record->trashed()
                && self::usuario()->can('update', $record))
            ->modalHeading(fn (Paquete $record): string => "Recordatorio de {$record->codigo}")
            ->modalDescription(fn (Paquete $record): ?string => self::avisoDeRepetido($record))
            ->modalWidth('md')
            ->modalSubmitActionLabel(fn (): string => self::avisos()->esSimulado() ? 'Enviar (modo de prueba)' : 'Enviar')
            ->schema([
                TextEntry::make('mensaje_recordatorio')
                    ->label('Mensaje')
                    ->state(fn (Paquete $record): HtmlString => Formato::parrafos(
                        self::avisos()->plantillaRecordatorio()?->mensajePara($record)
                            ?? 'No hay una plantilla de recordatorio activa.',
                    )),
            ])
            ->action(function (Paquete $record): void {
                $plantilla = self::avisos()->plantillaRecordatorio();

                if ($plantilla === null) {
                    Notification::make()
                        ->danger()
                        ->title('No se pudo enviar')
                        ->body('No hay una plantilla de recordatorio activa.')
                        ->send();

                    return;
                }

                self::notificar(self::avisos()->recordatorioManual($record, $plantilla, self::usuario()));
            });
    }

    /**
     * Resultado de un envío, también para "Reintentar" en la pantalla de Envíos.
     */
    public static function notificar(WhatsappEnvio $envio): void
    {
        if ($envio->estado === EstadoEnvio::Fallido) {
            Notification::make()
                ->danger()
                ->title('No se pudo enviar')
                ->body($envio->error)
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title($envio->simulado ? 'Recordatorio registrado (modo de prueba)' : 'Recordatorio en camino')
            ->body($envio->simulado ? 'WhatsApp todavía no está conectado: al cliente no le llegó nada.' : null)
            ->send();
    }

    private static function avisoDeRepetido(Paquete $paquete): ?string
    {
        $ultimo = self::avisos()->ultimoRecordatorio($paquete);

        return $ultimo?->created_at !== null
            ? "Ya se le envió un recordatorio {$ultimo->created_at->diffForHumans()}."
            : null;
    }

    private static function avisos(): AvisosWhatsApp
    {
        return app(AvisosWhatsApp::class);
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
