<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Enums\EstadoPaquete;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\Paquetes\Tables\PaquetesTable;
use App\Models\Paquete;
use App\Support\Formato;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListPaquetes extends ListRecords
{
    protected static string $resource = PaqueteResource::class;

    /** @var array<string, array<string, int>> Por filtros aplicados */
    private array $conteos = [];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo paquete')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function getSubheading(): string
    {
        $conteos = $this->conteos();

        return $this->activeTab === 'vencidos'
            ? Formato::cantidad($conteos['vencidos'], 'paquete vencido', 'paquetes vencidos')
            : Formato::cantidad($conteos['todos'], 'paquete', 'paquetes');
    }

    /**
     * Pestañas como en el sistema de referencia: Todos, por estado y Vencidos.
     * Los contadores respetan los filtros; se calculan al dibujar porque
     * Filament arma las pestañas antes de aplicar el filtro recién elegido.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [
            'todos' => Tab::make('Todos')
                ->badge(fn (): string => Formato::entero($this->conteos()['todos'])),
        ];

        foreach (EstadoPaquete::cases() as $estado) {
            $tabs[$estado->value] = Tab::make($estado->getLabel())
                ->badge(fn (): string => Formato::entero($this->conteos()[$estado->value]))
                ->modifyQueryUsing(fn ($query) => $query->where('estado', $estado));
        }

        $tabs['vencidos'] = Tab::make('Vencidos')
            ->badge(fn (): string => Formato::entero($this->conteos()['vencidos']))
            ->badgeColor('danger')
            ->modifyQueryUsing(fn ($query) => $query->vencidos()->reorder('vence_at'));

        return $tabs;
    }

    /**
     * Un solo recorrido por estado + vencidos, con los mismos filtros de la tabla.
     *
     * @return array<string, int>
     */
    private function conteos(): array
    {
        $clave = (string) json_encode($this->tableFilters);

        if (isset($this->conteos[$clave])) {
            return $this->conteos[$clave];
        }

        $porEstado = $this->consultaFiltrada()
            ->toBase()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $conteos = ['todos' => (int) $porEstado->sum()];

        foreach (EstadoPaquete::cases() as $estado) {
            $conteos[$estado->value] = (int) ($porEstado[$estado->value] ?? 0);
        }

        $conteos['vencidos'] = $this->consultaFiltrada()->vencidos()->count();

        return $this->conteos[$clave] = $conteos;
    }

    /**
     * Visibilidad + periodo + vencimiento + vendedor (lo que el usuario ve en la tabla, sin la pestaña).
     *
     * @return Builder<Paquete>
     */
    private function consultaFiltrada(): Builder
    {
        $filtros = $this->tableFilters ?? [];
        $query = PaquetesTable::aplicarPeriodo(PaqueteResource::getEloquentQuery(), (array) ($filtros['periodo'] ?? []));
        $query = PaquetesTable::aplicarVencimiento($query, (array) ($filtros['vence'] ?? []));

        $vendedor = $filtros['vendedor_id']['value'] ?? null;

        if (is_numeric($vendedor)) {
            $query->where('vendedor_id', (int) $vendedor);
        }

        return $query;
    }
}
