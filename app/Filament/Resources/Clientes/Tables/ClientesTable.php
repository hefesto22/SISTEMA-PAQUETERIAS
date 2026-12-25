<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Tables;

use App\Enums\EstadoPaquete;
use App\Models\Cliente;
use App\Models\ClienteTelefono;
use App\Models\User;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;

/**
 * Lista de clientes como en el sistema de referencia: nombre, teléfono,
 * cuántos pedidos tiene y si le falta la dirección; filtros por estado,
 * pedidos, vendedor, deuda y dirección.
 */
class ClientesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['telefonoPrincipal', 'vendedor', 'direcciones'])
                ->withCount(['paquetes', 'direcciones'])
                ->withSum(
                    ['paquetes as deuda_pendiente' => fn ($paquetes) => $paquetes->where('estado', EstadoPaquete::Pendiente)],
                    'precio',
                )
                ->withoutGlobalScopes([SoftDeletingScope::class]))
            ->columns([
                Split::make([
                    TextColumn::make('inicial')
                        ->label('')
                        ->state(fn (Cliente $record): string => self::inicial($record))
                        ->badge()
                        ->color('gray')
                        ->grow(false),
                    Stack::make([
                        TextColumn::make('nombre')
                            ->label('Nombre')
                            ->weight(FontWeight::SemiBold)
                            // Busca por nombre o por cualquier teléfono del cliente
                            ->searchable(query: fn ($query, string $search) => $query->buscar($search))
                            ->sortable(),
                        TextColumn::make('telefonoPrincipal.numero')
                            ->label('Teléfono')
                            ->formatStateUsing(fn (?string $state): string => ClienteTelefono::formatear($state))
                            ->icon(Heroicon::OutlinedPhone)
                            ->size(TextSize::Small)
                            ->color('gray')
                            ->placeholder('Sin teléfono'),
                        TextColumn::make('paquetes_count')
                            ->label('Pedidos')
                            ->formatStateUsing(fn ($state): string => (int) $state > 0
                                ? Formato::cantidad((int) $state, 'pedido', 'pedidos')
                                : 'Sin pedidos')
                            ->badge()
                            ->color('gray')
                            ->size(TextSize::ExtraSmall)
                            ->sortable(),
                    ])->space(1),
                    Stack::make([
                        TextColumn::make('sin_direccion')
                            ->label('')
                            ->state(fn (Cliente $record): ?string => (int) $record->direcciones_count === 0 ? 'Sin dirección' : null)
                            ->badge()
                            ->color('warning'),
                        TextColumn::make('deuda_pendiente')
                            ->label('Deuda')
                            ->state(fn (Cliente $record): ?string => (float) $record->getAttribute('deuda_pendiente') > 0
                                ? 'Debe '.Formato::lempiras($record->getAttribute('deuda_pendiente'))
                                : null)
                            ->badge()
                            ->color('danger')
                            ->sortable(),
                        TextColumn::make('vendedor.name')
                            ->label('Vendedor')
                            ->icon(Heroicon::OutlinedBuildingStorefront)
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->visible(fn (): bool => ! self::usuario()->veSoloLoSuyo()),
                    ])
                        ->alignEnd()
                        ->space(1)
                        ->grow(false),
                ])->from('sm'),
            ])
            ->defaultSort('nombre')
            ->filters([
                TrashedFilter::make()
                    ->label('Estado')
                    ->placeholder('Activos')
                    ->trueLabel('Todos')
                    ->falseLabel('Archivados'),
                SelectFilter::make('pedidos')
                    ->label('Pedidos')
                    ->placeholder('Todos')
                    ->options([
                        '1'  => '+1',
                        '2'  => '+2',
                        '3'  => '+3',
                        '5'  => '+5',
                        '10' => '+10',
                    ])
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null)
                        ? $query->has('paquetes', '>=', (int) $data['value'])
                        : $query),
                SelectFilter::make('vendedor_id')
                    ->label('Vendedor')
                    ->placeholder('Todos los vendedores')
                    ->relationship('vendedor', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => ! self::usuario()->veSoloLoSuyo()),
                TernaryFilter::make('deuda')
                    ->label('Deuda')
                    ->placeholder('Todas')
                    ->trueLabel('Con deuda')
                    ->falseLabel('Sin deuda')
                    ->queries(
                        true: fn ($query) => $query->whereHas('paquetes', fn ($paquetes) => $paquetes->where('estado', EstadoPaquete::Pendiente)),
                        false: fn ($query) => $query->whereDoesntHave('paquetes', fn ($paquetes) => $paquetes->where('estado', EstadoPaquete::Pendiente)),
                    ),
                TernaryFilter::make('direccion')
                    ->label('Dirección')
                    ->placeholder('Todas')
                    ->trueLabel('Con dirección')
                    ->falseLabel('Sin dirección')
                    ->queries(
                        true: fn ($query) => $query->whereHas('direcciones'),
                        false: fn ($query) => $query->whereDoesntHave('direcciones'),
                    ),
            ])
            ->filtersLayout(FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('copiarDatos')
                    ->label('Copiar datos')
                    ->tooltip('Copiar nombre, teléfono y dirección')
                    ->icon(Heroicon::OutlinedClipboardDocument)
                    ->iconButton()
                    ->color('gray')
                    ->alpineClickHandler(fn (Cliente $record): string => 'window.navigator.clipboard.writeText('
                        .Js::from(self::datosParaCopiar($record))
                        .'); $tooltip('.Js::from('Datos copiados').', { timeout: 1500 })'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Archivar'),
                    RestoreBulkAction::make()
                        ->label('Restaurar'),
                ]),
            ])
            ->emptyStateHeading('No hay clientes')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup);
    }

    /**
     * "Nombre / +504 9487-2194 / Barrio El Centro, Santa Rosa de Copán, Copán".
     */
    private static function datosParaCopiar(Cliente $cliente): string
    {
        $direccion = $cliente->direcciones->sortByDesc('es_principal')->first();

        return implode("\n", array_filter([
            $cliente->nombre,
            $cliente->telefonoPrincipal !== null ? ClienteTelefono::formatear($cliente->telefonoPrincipal->numero) : null,
            $direccion?->resumen(),
        ]));
    }

    private static function inicial(Cliente $record): string
    {
        $nombre = trim($record->nombre);

        return $nombre !== '' ? mb_strtoupper(mb_substr($nombre, 0, 1)) : '?';
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
