<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Tables;

use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\Actions\CambiarEstadoAction;
use App\Filament\Resources\Paquetes\Actions\DiasGraciaAction;
use App\Filament\Resources\Paquetes\Actions\RecordatorioAction;
use App\Models\Paquete;
use App\Models\User;
use App\Support\Formato;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\Layout\Component;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

/**
 * Lista de paquetes como en el sistema de referencia: cada fila es una
 * tarjeta (cliente, vendedor, precio, prendas, vencimiento y estado), con
 * filtro rápido de fecha arriba y los vencidos marcados en rojo.
 */
class PaquetesTable
{
    /** Periodos del filtro rápido (por fecha de creación). */
    public const PERIODOS = [
        Periodo::EstaSemana,
        Periodo::EsteMes,
        Periodo::UltimosDosMeses,
        Periodo::Todo,
        Periodo::Personalizado,
    ];

    public const PERIODO_PREDETERMINADO = Periodo::UltimosDosMeses;

    public static function configure(Table $table): Table
    {
        return $table
            // El cliente se carga aunque esté archivado, para que el paquete siga mostrando de quién es
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['cliente' => fn ($clientes) => $clientes->withTrashed(), 'vendedor'])
                ->withoutGlobalScopes([SoftDeletingScope::class]))
            ->columns(self::columnas())
            ->recordClasses(fn (Paquete $record): ?string => self::clasesDeFila($record))
            ->defaultSort('created_at', 'desc')
            ->filters([
                Filter::make('periodo')
                    ->schema([
                        ToggleButtons::make('periodo')
                            ->hiddenLabel()
                            ->options(self::opcionesDePeriodo())
                            ->default(self::PERIODO_PREDETERMINADO->value)
                            ->inline()
                            ->columnSpanFull(),
                        DatePicker::make('desde')
                            ->label('Desde')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->visible(fn (Get $get): bool => $get('periodo') === Periodo::Personalizado->value),
                        DatePicker::make('hasta')
                            ->label('Hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->visible(fn (Get $get): bool => $get('periodo') === Periodo::Personalizado->value),
                    ])
                    ->columns(['md' => 2])
                    ->columnSpan(['md' => 2])
                    ->query(fn ($query, array $data) => self::aplicarPeriodo($query, $data))
                    ->indicateUsing(fn (array $data): ?string => self::indicadorDePeriodo($data)),
                Filter::make('vence')
                    ->schema([
                        DatePicker::make('desde')
                            ->label('Vence desde')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('hasta')
                            ->label('Vence hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->columnSpan(['md' => 2])
                    ->query(fn ($query, array $data) => self::aplicarVencimiento($query, $data))
                    ->indicateUsing(function (array $data): ?string {
                        [$desde, $hasta] = Periodo::Personalizado->rango($data['desde'] ?? null, $data['hasta'] ?? null);

                        return $desde === null && $hasta === null
                            ? null
                            : 'Vence: '.lcfirst(Periodo::describir($desde, $hasta));
                    }),
                SelectFilter::make('vendedor_id')
                    ->label('Vendedor')
                    ->placeholder('Todos los vendedores')
                    ->relationship('vendedor', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => ! self::usuario()->veSoloLoSuyo()),
                TrashedFilter::make()
                    ->label('Archivados')
                    ->placeholder('Sin archivados')
                    ->trueLabel('Con archivados')
                    ->falseLabel('Solo archivados'),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['md' => 4])
            ->deferFilters(false)
            ->recordActions([
                RecordatorioAction::make()
                    ->iconButton(),
                DiasGraciaAction::make()
                    ->iconButton(),
                CambiarEstadoAction::make()
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CambiarEstadoAction::bulk(),
                    DeleteBulkAction::make()
                        ->label('Archivar'),
                    RestoreBulkAction::make()
                        ->label('Restaurar'),
                ]),
            ])
            ->emptyStateHeading('No hay paquetes')
            ->emptyStateDescription('Prueba con otro periodo o crea un paquete nuevo.')
            ->emptyStateIcon(Heroicon::OutlinedCube);
    }

    /**
     * Fila tipo tarjeta (se reutiliza en la ficha del cliente).
     *
     * @return array<Column|Component>
     */
    public static function columnas(): array
    {
        return [
            Split::make([
                TextColumn::make('inicial')
                    ->label('')
                    ->state(fn (Paquete $record): string => self::inicial($record))
                    ->badge()
                    ->color('gray')
                    ->grow(false),
                Stack::make([
                    TextColumn::make('codigo')
                        ->label('Código')
                        ->weight(FontWeight::Bold)
                        ->fontFamily(FontFamily::Mono)
                        // Busca por código (PKG-015093 o 15093), nombre o teléfono del cliente
                        ->searchable(query: fn ($query, string $search) => $query->buscar($search))
                        ->sortable(),
                    TextColumn::make('cliente.nombre')
                        ->label('Cliente'),
                    TextColumn::make('vendedor.name')
                        ->label('Vendedor')
                        ->icon(Heroicon::OutlinedBuildingStorefront)
                        ->size(TextSize::ExtraSmall)
                        ->color('gray')
                        ->placeholder('Sin vendedor'),
                    Split::make([
                        TextColumn::make('precio')
                            ->label('Precio')
                            ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                            ->weight(FontWeight::SemiBold)
                            ->grow(false)
                            ->sortable(),
                        TextColumn::make('cantidad_prendas')
                            ->label('Prendas')
                            ->formatStateUsing(fn ($state): string => '· '.Formato::cantidad((int) $state, 'prenda', 'prendas'))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->grow(false),
                        TextColumn::make('created_at')
                            ->label('Creado')
                            ->formatStateUsing(fn (Paquete $record): string => '· '.$record->created_at?->diffForHumans())
                            ->dateTimeTooltip('d/m/Y H:i')
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->sortable(),
                    ]),
                    TextColumn::make('vence_at')
                        ->label('Vence')
                        ->formatStateUsing(fn (Paquete $record): string => ($record->estaVencido() ? 'Venció ' : 'Vence ').Formato::fechaCorta($record->vence_at))
                        ->icon(Heroicon::OutlinedCalendar)
                        ->size(TextSize::ExtraSmall)
                        ->color(fn (Paquete $record): string => $record->estaVencido() ? 'danger' : 'gray')
                        ->sortable(),
                    TextColumn::make('aviso_vencido')
                        ->label('')
                        ->state(fn (Paquete $record): ?string => $record->estaVencido()
                            ? 'VENCIDO hace '.Formato::cantidad($record->diasVencido(), 'día', 'días')
                            : null)
                        ->badge()
                        ->color('danger')
                        ->icon(Heroicon::OutlinedExclamationTriangle),
                ])->space(1),
                Stack::make([
                    TextColumn::make('estado')
                        ->label('Estado')
                        ->badge(),
                    TextColumn::make('marca_vencido')
                        ->label('')
                        ->state(fn (Paquete $record): ?string => $record->estaVencido() ? 'Vencido' : null)
                        ->badge()
                        ->color('danger'),
                ])
                    ->alignEnd()
                    ->space(1)
                    ->grow(false),
            ])->from('sm'),
        ];
    }

    /**
     * Los vencidos llevan un borde rojo a la izquierda.
     */
    public static function clasesDeFila(Paquete $record): ?string
    {
        return $record->estaVencido() ? 'border-s-4 border-s-danger-500' : null;
    }

    /**
     * @return array<string, string>
     */
    public static function opcionesDePeriodo(): array
    {
        $opciones = [];

        foreach (self::PERIODOS as $periodo) {
            $opciones[$periodo->value] = $periodo->getLabel();
        }

        return $opciones;
    }

    /**
     * Aplica el filtro de periodo (fecha de creación) a una consulta de paquetes.
     * Lo usan la tabla y los contadores de las pestañas.
     *
     * @param Builder<Paquete> $query
     * @param array<string, mixed> $data
     *
     * @return Builder<Paquete>
     */
    public static function aplicarPeriodo(Builder $query, array $data): Builder
    {
        $periodo = Periodo::tryFrom((string) ($data['periodo'] ?? '')) ?? self::PERIODO_PREDETERMINADO;
        [$desde, $hasta] = $periodo->rango($data['desde'] ?? null, $data['hasta'] ?? null);

        return $query->creadosEntre($desde, $hasta);
    }

    /**
     * Aplica el filtro de fecha de vencimiento; también lo usan los contadores.
     *
     * @param Builder<Paquete> $query
     * @param array<string, mixed> $data
     *
     * @return Builder<Paquete>
     */
    public static function aplicarVencimiento(Builder $query, array $data): Builder
    {
        [$desde, $hasta] = Periodo::Personalizado->rango($data['desde'] ?? null, $data['hasta'] ?? null);

        return $query->vencenEntre($desde, $hasta);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function indicadorDePeriodo(array $data): ?string
    {
        $periodo = Periodo::tryFrom((string) ($data['periodo'] ?? '')) ?? self::PERIODO_PREDETERMINADO;

        if ($periodo === self::PERIODO_PREDETERMINADO) {
            return null;
        }

        if ($periodo === Periodo::Personalizado) {
            [$desde, $hasta] = $periodo->rango($data['desde'] ?? null, $data['hasta'] ?? null);

            return Periodo::describir($desde, $hasta);
        }

        return $periodo->getLabel();
    }

    private static function inicial(Paquete $record): string
    {
        $nombre = trim($record->cliente->nombre);

        return $nombre !== '' ? mb_strtoupper(mb_substr($nombre, 0, 1)) : '?';
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
