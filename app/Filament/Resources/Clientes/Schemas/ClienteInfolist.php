<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Schemas;

use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\ClienteTelefono;
use App\Support\Formato;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;

/**
 * Ficha del cliente como en el sistema de referencia: datos básicos,
 * teléfonos, direcciones y vendedor asignado (los paquetes van debajo).
 */
class ClienteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos básicos')
                    ->icon(Heroicon::OutlinedIdentification)
                    ->schema([
                        TextEntry::make('nombre')
                            ->label('Nombre')
                            ->weight(FontWeight::SemiBold),
                        TextEntry::make('email')
                            ->label('Correo')
                            ->placeholder('—')
                            ->copyable(),
                        TextEntry::make('notas')
                            ->label('Notas')
                            ->placeholder('—'),
                    ])
                    ->inlineLabel(),

                Section::make('Resumen')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->schema([
                        TextEntry::make('paquetes_total')
                            ->label('Paquetes')
                            ->state(fn (Cliente $record): string => Formato::entero($record->paquetes()->count())),
                        TextEntry::make('deuda')
                            ->label('Debe')
                            ->state(fn (Cliente $record): string => Formato::lempiras($record->deudaPendiente()))
                            ->color(fn (Cliente $record): string => $record->deudaPendiente() > 0 ? 'warning' : 'gray')
                            ->weight(FontWeight::Bold),
                        TextEntry::make('vencidos')
                            ->label('Vencidos')
                            ->state(fn (Cliente $record): string => Formato::entero($record->paquetes()->vencidos()->count()))
                            ->color(fn (string $state): string => $state !== '0' ? 'danger' : 'gray'),
                    ])
                    ->columns(3),

                Section::make('Teléfonos')
                    ->icon(Heroicon::OutlinedPhone)
                    ->schema([
                        RepeatableEntry::make('telefonos')
                            ->hiddenLabel()
                            ->placeholder('Sin teléfonos registrados.')
                            ->schema([
                                TextEntry::make('numero')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (?string $state): string => ClienteTelefono::formatear($state))
                                    ->icon(Heroicon::OutlinedPhone)
                                    ->suffix(fn (ClienteTelefono $record): string => $record->es_principal ? '  · Principal' : '')
                                    ->url(fn (ClienteTelefono $record): string => 'tel:+504'.$record->numero)
                                    ->copyable(),
                            ]),
                    ]),

                Section::make('Direcciones')
                    ->icon(Heroicon::OutlinedMapPin)
                    ->schema([
                        RepeatableEntry::make('direcciones')
                            ->hiddenLabel()
                            ->placeholder('Sin dirección registrada.')
                            ->schema([
                                TextEntry::make('direccion')
                                    ->hiddenLabel()
                                    ->state(fn (ClienteDireccion $record): string => $record->resumen())
                                    ->suffix(fn (ClienteDireccion $record): string => $record->es_principal ? '  · Principal' : '')
                                    ->icon(Heroicon::OutlinedMapPin),
                            ]),
                    ]),

                Section::make('Administración')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->schema([
                        TextEntry::make('vendedor.name')
                            ->label('Vendedor asignado')
                            ->placeholder('Sin asignar')
                            ->helperText(fn (Cliente $record): ?string => $record->vendedor?->email),
                        TextEntry::make('created_at')
                            ->label('Cliente desde')
                            ->formatStateUsing(fn (Cliente $record): string => Formato::fechaLarga($record->created_at)),
                    ])
                    ->inlineLabel(),
            ])
            ->columns(2);
    }
}
