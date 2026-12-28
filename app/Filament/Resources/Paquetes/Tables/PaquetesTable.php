<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Tables;

use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\Actions\CambiarEstadoAction;
use App\Filament\Resources\Paquetes\Actions\DiasGraciaAction;
use App\Filament\Resources\Paquetes\Actions\RecordatorioAction;
use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Models\User;
use App\Support\FichaPaquete;
use App\Support\Formato;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

/**
 * Lista de paquetes: una fila por paquete con su plazo en palabras y el botón
 * del paso que sigue. En pantallas chicas cada fila se dibuja como tarjeta
 * (columna "tarjeta" y los estilos .paq-tarjeta del tema).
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
            ->modifyQueryUsing(fn ($query) => self::conRelaciones($query)
                ->withoutGlobalScopes([SoftDeletingScope::class]))
            ->columns(self::columnas())
            ->extraAttributes(['class' => 'paq-tabla'])
            // Sin esto Filament llevaría a Editar, por estar en el menú de la fila
            ->recordUrl(fn (Paquete $record): string => PaqueteResource::getUrl('view', ['record' => $record]))
            ->recordClasses(fn (Paquete $record): ?string => self::clasesDeFila($record))
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Buscar por código, cliente o teléfono')
            ->filters([
                Filter::make('periodo')
                    ->schema([
                        // En la computadora el periodo se elige en la barra de la tabla
                        Select::make('periodo')
                            ->label('Periodo')
                            ->options(self::opcionesDePeriodo())
                            ->default(self::PERIODO_PREDETERMINADO->value)
                            ->selectablePlaceholder(false)
                            ->extraFieldWrapperAttributes(['class' => 'paq-filtro-chico']),
                        DatePicker::make('desde')
                            ->label('Creado desde')
                            ->visible(fn (Get $get): bool => $get('periodo') === Periodo::Personalizado->value),
                        DatePicker::make('hasta')
                            ->label('Creado hasta')
                            ->visible(fn (Get $get): bool => $get('periodo') === Periodo::Personalizado->value),
                    ])
                    ->query(fn ($query, array $data) => self::aplicarPeriodo($query, $data))
                    ->resetState(['periodo' => self::PERIODO_PREDETERMINADO->value])
                    // En Vencidos el periodo se abre solo: no es un filtro que haya puesto alguien
                    ->indicateUsing(fn (array $data, HasTable $livewire): ?string => $livewire instanceof ListPaquetes && $livewire->abrioElPeriodo()
                        ? null
                        : self::indicadorDePeriodo($data)),
                SelectFilter::make('vendedor_id')
                    ->label('Vendedor')
                    ->placeholder('Todos los vendedores')
                    ->options(fn (): array => self::vendedores())
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field->extraFieldWrapperAttributes(['class' => 'paq-filtro-chico']))
                    ->visible(fn (): bool => ! self::usuario()->veSoloLoSuyo()),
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
                    ->query(fn ($query, array $data) => self::aplicarVencimiento($query, $data))
                    ->indicateUsing(function (array $data): ?string {
                        [$desde, $hasta] = Periodo::Personalizado->rango($data['desde'] ?? null, $data['hasta'] ?? null);

                        return $desde === null && $hasta === null
                            ? null
                            : 'Vence: '.lcfirst(Periodo::describir($desde, $hasta));
                    }),
                TrashedFilter::make()
                    ->label('Archivados')
                    ->placeholder('Sin archivados')
                    ->trueLabel('Con archivados')
                    ->falseLabel('Solo archivados'),
            ])
            ->filtersLayout(FiltersLayout::Dropdown)
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->labeledFrom('xl')
                ->label('Más filtros')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('gray')
                // Filament muestra el contador aunque sea cero
                ->extraAttributes(fn (): array => $table->isFiltered() ? [] : ['class' => 'paq-sin-filtros']))
            ->deferFilters(false)
            ->recordActions(self::acciones())
            ->toolbarActions([
                BulkActionGroup::make([
                    CambiarEstadoAction::bulk(),
                    DeleteBulkAction::make()
                        ->label('Archivar'),
                    RestoreBulkAction::make()
                        ->label('Restaurar'),
                ])
                    ->label('Acciones'),
            ])
            ->emptyStateHeading('No hay paquetes')
            ->emptyStateDescription('Prueba con otro periodo o crea un paquete nuevo.')
            ->emptyStateIcon(Heroicon::OutlinedCube);
    }

    /**
     * Las columnas de la lista; en la ficha de un cliente sobran el cliente y
     * su vendedor.
     *
     * @return array<Column>
     */
    public static function columnas(bool $deUnCliente = false): array
    {
        return [
            ViewColumn::make('tarjeta')
                ->label('')
                ->view('filament.paquetes.tarjeta')
                ->viewData(['deUnCliente' => $deUnCliente])
                ->hiddenFrom('xl'),
            TextColumn::make('codigo')
                ->label('Paquete')
                ->weight(FontWeight::SemiBold)
                ->description(fn (Paquete $record): string => ucfirst((string) $record->created_at?->diffForHumans()))
                // Busca por código (PKG-015093 o 15093), nombre o teléfono del cliente
                ->searchable(query: fn ($query, string $search) => $query->buscar($search))
                ->sortable(['created_at'])
                ->visibleFrom('xl'),
            TextColumn::make('cliente.nombre')
                ->label('Cliente')
                ->weight(FontWeight::Medium)
                ->description(fn (Paquete $record): string => ClienteTelefono::formatear($record->cliente?->telefonoPrincipal?->numero) ?: 'Sin teléfono')
                ->limit(28)
                ->hidden($deUnCliente)
                ->visibleFrom('xl'),
            TextColumn::make('vendedor.name')
                ->label('Vendedor')
                ->placeholder('Sin asignar')
                ->extraCellAttributes(['class' => 'paq-col-vendedor'])
                ->extraHeaderAttributes(['class' => 'paq-col-vendedor'])
                ->hidden(fn (): bool => $deUnCliente || self::usuario()->veSoloLoSuyo())
                ->visibleFrom('xl'),
            TextColumn::make('precio')
                ->label('Total')
                ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                ->weight(FontWeight::SemiBold)
                ->description(fn (Paquete $record): string => Formato::cantidad($record->cantidad_prendas, 'prenda', 'prendas'))
                ->alignEnd()
                ->sortable()
                ->visibleFrom('xl'),
            TextColumn::make('estado')
                ->label('Estado')
                ->badge()
                ->formatStateUsing(fn (Paquete $record): string => $record->estaVencido() ? 'Vencido' : $record->estado->getLabel())
                ->color(fn (Paquete $record): string => $record->estaVencido() ? 'danger' : $record->estado->getColor())
                ->icon(fn (Paquete $record): Heroicon => $record->estaVencido() ? Heroicon::OutlinedExclamationTriangle : $record->estado->getIcon())
                ->visibleFrom('xl'),
            TextColumn::make('vence_at')
                ->label('Plazo')
                ->formatStateUsing(fn (Paquete $record): string => (new FichaPaquete($record))->plazoEnLaLista()['texto'])
                ->color(fn (Paquete $record): ?string => (new FichaPaquete($record))->plazoEnLaLista()['color'])
                ->weight(FontWeight::Medium)
                ->description(fn (Paquete $record): string => (new FichaPaquete($record))->plazoEnLaLista()['detalle'])
                ->sortable()
                ->visibleFrom('xl'),
        ];
    }

    /**
     * Lo de todos los días a la vista (el paso que sigue y el recordatorio) y
     * lo demás en los tres puntos.
     *
     * @return array<Action|ActionGroup>
     */
    public static function acciones(): array
    {
        return [
            CambiarEstadoAction::avanzar()
                ->label(fn (Paquete $record): string => $record->estado->siguiente()?->verbo() ?? '')
                ->icon(null)
                ->color('gray')
                ->button(),
            RecordatorioAction::make()
                ->iconButton(),
            ActionGroup::make([
                CambiarEstadoAction::make()
                    ->tooltip(null),
                DiasGraciaAction::make()
                    ->label('Dar más días de gracia')
                    ->tooltip(null),
                EditAction::make()
                    ->color('gray')
                    ->url(fn (Paquete $record): string => PaqueteResource::getUrl('edit', ['record' => $record])),
            ])
                ->label('Más opciones')
                ->color('gray'),
        ];
    }

    /**
     * Lo que se muestra de cada paquete, cargado de una vez. El cliente sale
     * aunque esté archivado.
     *
     * @param Builder<Paquete> $query
     *
     * @return Builder<Paquete>
     */
    public static function conRelaciones(Builder $query): Builder
    {
        return $query->with([
            'cliente' => fn ($clientes) => $clientes->withTrashed()->with('telefonoPrincipal'),
            'vendedor',
        ]);
    }

    /**
     * Los vencidos llevan un fondo rojo suave.
     */
    public static function clasesDeFila(Paquete $record): ?string
    {
        return $record->estaVencido() ? 'paq-fila-vencida' : null;
    }

    /**
     * @return array<int, string>
     */
    public static function vendedores(): array
    {
        return User::query()
            ->whereHas('roles', fn ($roles) => $roles->where('name', User::ROL_VENDEDOR))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function opcionesDePeriodo(): array
    {
        $opciones = [];

        foreach (self::PERIODOS as $periodo) {
            $opciones[$periodo->value] = $periodo === Periodo::Todo ? 'Todas las fechas' : $periodo->getLabel();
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

        return self::opcionesDePeriodo()[$periodo->value] ?? $periodo->getLabel();
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
