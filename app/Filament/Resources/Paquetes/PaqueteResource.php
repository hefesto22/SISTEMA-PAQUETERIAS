<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes;

use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\Pages\CreatePaquete;
use App\Filament\Resources\Paquetes\Pages\EditPaquete;
use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Filament\Resources\Paquetes\Pages\ViewPaquete;
use App\Filament\Resources\Paquetes\Schemas\PaqueteForm;
use App\Filament\Resources\Paquetes\Schemas\PaqueteInfolist;
use App\Filament\Resources\Paquetes\Tables\PaquetesTable;
use App\Models\Paquete;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

class PaqueteResource extends Resource
{
    protected static ?string $model = Paquete::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $recordTitleAttribute = 'codigo';

    protected static ?string $modelLabel = 'Paquete';

    protected static ?string $pluralModelLabel = 'Paquetes';

    protected static ?int $navigationSort = 2;

    /**
     * Paquetes vencidos (pendientes con el plazo cumplido) que ve el usuario.
     * Lo usa el elemento "Vencidos" del menú.
     */
    public static function cantidadVencidos(): int
    {
        $usuario = Auth::user();

        return $usuario instanceof User
            ? Paquete::query()->visiblePara($usuario)->vencidos()->count()
            : 0;
    }

    /**
     * La lista en una pestaña, con las mismas fechas y vendedor con que se
     * contó donde está el enlace. Sin fechas abre todo el historial: la lista
     * sola abre en los últimos 2 meses y escondería los vencidos más viejos.
     *
     * @param bool $porVencimiento Las fechas son de vencimiento y no de creación
     */
    public static function urlDePestana(
        string $pestana,
        ?CarbonImmutable $desde = null,
        ?CarbonImmutable $hasta = null,
        ?int $vendedorId = null,
        bool $porVencimiento = false,
    ): string {
        $fechas = array_filter(['desde' => $desde?->toDateString(), 'hasta' => $hasta?->toDateString()]);
        $filtros = ['periodo' => ['periodo' => Periodo::Todo->value]];

        if ($fechas !== []) {
            $filtros = $porVencimiento
                ? [...$filtros, 'vence' => $fechas]
                : ['periodo' => ['periodo' => Periodo::Personalizado->value, ...$fechas]];
        }

        if ($vendedorId !== null) {
            $filtros['vendedor_id'] = ['value' => $vendedorId];
        }

        return self::getUrl('index', ['tab' => $pestana, 'filters' => $filtros]);
    }

    /**
     * "Paquetes" no queda marcado en el menú cuando se está en la pestaña de
     * vencidos: esa tiene su propio elemento, como en el sistema de referencia.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->activeWhen(
                fn (): bool => original_request()->routeIs(static::getRouteBaseName().'.*')
                    && original_request()->query('tab') !== 'vencidos',
            ),
            parent::getNavigationItems(),
        );
    }

    public static function form(Schema $schema): Schema
    {
        return PaqueteForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PaqueteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PaquetesTable::configure($table);
    }

    /**
     * La ficha de un paquete archivado se puede abrir (para restaurarlo).
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /**
     * Un vendedor solo ve sus paquetes.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        /** @var User|null $usuario */
        $usuario = Auth::user();

        return $usuario !== null && $usuario->veSoloLoSuyo()
            ? $query->where('vendedor_id', $usuario->id)
            : $query;
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListPaquetes::route('/'),
            'create' => CreatePaquete::route('/create'),
            'view'   => ViewPaquete::route('/{record}'),
            'edit'   => EditPaquete::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['codigo', 'cliente.nombre'];
    }
}
