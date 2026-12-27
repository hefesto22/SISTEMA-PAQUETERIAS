<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappEnvios\Tables;

use App\Enums\EstadoEnvio;
use App\Filament\Resources\Paquetes\Actions\RecordatorioAction;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\ClienteTelefono;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Services\AvisosWhatsApp;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class WhatsappEnviosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with([
                'paquete.cliente' => fn ($clientes) => $clientes->withoutGlobalScope(SoftDeletingScope::class),
                'usuario',
            ]))
            ->columns([
                TextColumn::make('paquete.codigo')
                    ->label('Paquete')
                    ->weight(FontWeight::SemiBold)
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (WhatsappEnvio $record): string => PaqueteResource::getUrl('view', ['record' => $record->paquete_id]))
                    ->searchable(query: fn ($query, string $search) => $query
                        ->whereHas('paquete', fn ($paquetes) => $paquetes->buscar($search))),
                TextColumn::make('paquete.cliente.nombre')
                    ->label('Cliente')
                    ->description(fn (WhatsappEnvio $record): string => ClienteTelefono::formatear($record->telefono) ?: 'Sin teléfono')
                    ->limit(40),
                TextColumn::make('plantilla_clave')
                    ->label('Plantilla')
                    ->fontFamily(FontFamily::Mono)
                    ->size(TextSize::ExtraSmall)
                    ->color('gray')
                    ->visibleFrom('md'),
                TextColumn::make('motivo')
                    ->label('Origen')
                    ->badge()
                    ->color('gray')
                    ->visibleFrom('md'),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->description(fn (WhatsappEnvio $record): ?string => $record->error
                        ?? ($record->simulado ? 'De prueba' : null)),
                TextColumn::make('created_at')
                    ->label('Cuándo')
                    ->since()
                    ->tooltip(fn (WhatsappEnvio $record): string => self::fechaYHora($record))
                    ->color('gray')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordAction('verMensaje')
            ->recordActions([
                self::verMensaje(),
                self::reintentar(),
            ])
            ->emptyStateHeading('No hay envíos')
            ->emptyStateDescription('Aquí aparece cada mensaje de WhatsApp que se manda a un cliente.')
            ->emptyStateIcon(Heroicon::OutlinedPaperAirplane);
    }

    private static function verMensaje(): Action
    {
        return Action::make('verMensaje')
            ->label('Ver mensaje')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->iconButton()
            ->tooltip('Ver mensaje')
            ->modalHeading(fn (WhatsappEnvio $record): string => 'Mensaje de '.$record->paquete?->codigo)
            ->modalWidth('md')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->schema([
                TextEntry::make('mensaje')
                    ->hiddenLabel()
                    ->state(fn (WhatsappEnvio $record): HtmlString => Formato::parrafos($record->mensaje)),
                TextEntry::make('error')
                    ->label('Error')
                    ->color('danger')
                    ->visible(fn (WhatsappEnvio $record): bool => $record->error !== null),
                TextEntry::make('desde')
                    ->label('Desde')
                    ->formatStateUsing(fn (string $state): string => ClienteTelefono::formatear($state))
                    ->placeholder('Número general: el vendedor no tenía uno conectado'),
                TextEntry::make('usuario.name')
                    ->label('Enviado por')
                    ->placeholder('El sistema'),
                TextEntry::make('created_at')
                    ->label('Fecha')
                    ->formatStateUsing(fn (WhatsappEnvio $record): string => self::fechaYHora($record)),
            ]);
    }

    private static function reintentar(): Action
    {
        return Action::make('reintentar')
            ->label('Reintentar')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->iconButton()
            ->tooltip('Reintentar')
            ->visible(function (WhatsappEnvio $record): bool {
                /** @var User $usuario */
                $usuario = Auth::user();

                return $record->estado === EstadoEnvio::Fallido
                    && $record->paquete !== null
                    && ! $record->paquete->trashed()
                    && $usuario->can('update', $record->paquete);
            })
            ->requiresConfirmation()
            ->modalHeading('Reintentar el envío')
            ->modalDescription('Se manda de nuevo, con el texto vigente de la plantilla, al teléfono que el cliente tiene registrado ahora.')
            ->modalSubmitActionLabel('Reintentar')
            ->action(function (WhatsappEnvio $record): void {
                RecordatorioAction::notificar(app(AvisosWhatsApp::class)->reintentar($record));
            });
    }

    private static function fechaYHora(WhatsappEnvio $envio): string
    {
        return Formato::fechaLarga($envio->created_at).', '.$envio->created_at?->format('h:i a');
    }
}
