<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Schemas;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Paquetes\Actions\DiasGraciaAction;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Models\PaqueteMovimiento;
use App\Models\WhatsappEnvio;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;

/**
 * Ficha del paquete como en el sistema de referencia: datos del paquete,
 * cliente e historial de actividad.
 */
class PaqueteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del paquete')
                    ->icon(Heroicon::OutlinedCube)
                    ->schema([
                        TextEntry::make('codigo')
                            ->label('Código')
                            ->weight(FontWeight::Bold)
                            ->fontFamily(FontFamily::Mono)
                            ->copyable(),
                        TextEntry::make('estado')
                            ->label('Estado')
                            ->badge()
                            ->suffix(fn (Paquete $record): string => $record->estaCobrado() ? '  · Cobrado' : ''),
                        TextEntry::make('aviso_vencido')
                            ->label('Atención')
                            ->state(fn (Paquete $record): string => 'VENCIDO hace '.Formato::cantidad($record->diasVencido(), 'día', 'días'))
                            ->badge()
                            ->color('danger')
                            ->icon(Heroicon::OutlinedExclamationTriangle)
                            ->visible(fn (Paquete $record): bool => $record->estaVencido()),
                        TextEntry::make('precio')
                            ->label('Precio')
                            ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                            ->weight(FontWeight::Bold),
                        TextEntry::make('cantidad_prendas')
                            ->label('Prendas')
                            ->formatStateUsing(fn ($state): string => Formato::cantidad((int) $state, 'prenda', 'prendas')),
                        TextEntry::make('dias_gracia')
                            ->label('Días de gracia')
                            ->formatStateUsing(fn ($state): string => Formato::cantidad((int) $state, 'día', 'días'))
                            ->helperText(fn (Paquete $record): ?string => $record->puedeEditarGracia()
                                ? null
                                : 'La gracia solo se puede modificar mientras el paquete esté pendiente.')
                            ->hintAction(DiasGraciaAction::make()->label('Editar')->link()),
                        TextEntry::make('vence_at')
                            ->label(fn (Paquete $record): string => $record->estaVencido() ? 'Venció' : 'Vence')
                            ->formatStateUsing(fn (Paquete $record): string => Formato::fechaLarga($record->vence_at))
                            ->color(fn (Paquete $record): ?string => $record->estaVencido() ? 'danger' : null),
                        TextEntry::make('created_at')
                            ->label('Creado')
                            ->formatStateUsing(fn (Paquete $record): string => Formato::fechaLarga($record->created_at).' ('.$record->created_at?->diffForHumans().')'),
                        TextEntry::make('descripcion')
                            ->label('Descripción')
                            ->placeholder('Sin descripción'),
                    ])
                    ->inlineLabel()
                    ->columnSpanFull(),

                Section::make('Cliente')
                    ->icon(Heroicon::OutlinedUser)
                    ->schema([
                        TextEntry::make('cliente.nombre')
                            ->label('Nombre')
                            ->weight(FontWeight::SemiBold)
                            ->hintAction(
                                Action::make('verCliente')
                                    ->label('Ver cliente')
                                    ->link()
                                    ->url(fn (Paquete $record): string => ClienteResource::getUrl('view', ['record' => $record->cliente_id])),
                            ),
                        TextEntry::make('cliente.telefonoPrincipal.numero')
                            ->label('Teléfono')
                            ->formatStateUsing(fn (?string $state): string => ClienteTelefono::formatear($state))
                            ->placeholder('—')
                            ->copyable(),
                        TextEntry::make('vendedor.name')
                            ->label('Vendedor')
                            ->placeholder('Sin asignar'),
                    ])
                    ->inlineLabel()
                    ->columnSpanFull(),

                Section::make('Mensajes de WhatsApp')
                    ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                    ->description(fn (Paquete $record): string => Formato::cantidad($record->envios()->count(), 'mensaje', 'mensajes'))
                    ->collapsible()
                    ->collapsed()
                    ->visible(fn (Paquete $record): bool => $record->envios()->exists())
                    ->schema([
                        RepeatableEntry::make('envios')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('plantilla_clave')
                                    ->hiddenLabel()
                                    ->weight(FontWeight::Medium)
                                    ->helperText(fn (WhatsappEnvio $record): string => self::detalleEnvio($record)),
                                TextEntry::make('estado')
                                    ->hiddenLabel()
                                    ->badge(),
                                TextEntry::make('created_at')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (WhatsappEnvio $record): string => Formato::fechaCorta($record->created_at)
                                        .' '.$record->created_at?->year.', '.$record->created_at?->format('h:i a'))
                                    ->color('gray')
                                    ->alignEnd(),
                            ])
                            ->columns(3),
                    ])
                    ->columnSpanFull(),

                Section::make('Historial de actividad')
                    ->icon(Heroicon::OutlinedClock)
                    ->description(fn (Paquete $record): string => Formato::cantidad($record->movimientos()->count(), 'registro', 'registros'))
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        RepeatableEntry::make('movimientos')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('estado_nuevo')
                                    ->hiddenLabel()
                                    ->state(fn (PaqueteMovimiento $record): string => self::tituloMovimiento($record))
                                    ->icon(fn (PaqueteMovimiento $record): Heroicon => $record->estado_anterior === null
                                        ? Heroicon::OutlinedPlusCircle
                                        : Heroicon::OutlinedArrowsRightLeft)
                                    ->weight(FontWeight::Medium)
                                    ->helperText(fn (PaqueteMovimiento $record): string => 'Por '.($record->usuario->name ?? 'el sistema')
                                        .($record->nota !== null && $record->nota !== '' ? ' · '.$record->nota : '')),
                                TextEntry::make('created_at')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (PaqueteMovimiento $record): string => Formato::fechaCorta($record->created_at)
                                        .' '.$record->created_at?->year.', '.$record->created_at?->format('h:i a'))
                                    ->color('gray')
                                    ->alignEnd(),
                            ])
                            ->columns(2),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    private static function detalleEnvio(WhatsappEnvio $envio): string
    {
        return implode(' · ', array_filter([
            $envio->motivo->getLabel(),
            ClienteTelefono::formatear($envio->telefono),
            $envio->desde !== null ? 'desde '.ClienteTelefono::formatear($envio->desde) : null,
            $envio->usuario?->name,
            $envio->error,
            $envio->simulado ? 'de prueba' : null,
        ]));
    }

    private static function tituloMovimiento(PaqueteMovimiento $movimiento): string
    {
        if ($movimiento->estado_anterior === null) {
            return 'Paquete creado';
        }

        return "Cambio de estado: {$movimiento->estado_anterior->getLabel()} → {$movimiento->estado_nuevo->getLabel()}";
    }
}
