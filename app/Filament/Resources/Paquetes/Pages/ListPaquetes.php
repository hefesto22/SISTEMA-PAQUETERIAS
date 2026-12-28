<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Pages;

use App\Enums\EstadoPaquete;
use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\Paquetes\Tables\PaquetesTable;
use App\Models\Paquete;
use App\Support\Formato;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

class ListPaquetes extends ListRecords
{
    protected static string $resource = PaqueteResource::class;

    /** El periodo que tenía la lista antes de entrar a Vencidos, para devolverlo al salir. */
    #[Locked]
    public ?string $periodoAnterior = null;

    /** @var array<string, array<string, int>> Por filtros aplicados */
    private array $conteos = [];

    public function mount(): void
    {
        parent::mount();

        $this->ajustarPeriodo();

        // Desde el menú, Vencidos ya viene en "Todo": al salir, el periodo de siempre
        if ($this->periodoAnterior === Periodo::Todo->value) {
            $this->periodoAnterior = PaquetesTable::PERIODO_PREDETERMINADO->value;
        }
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->ajustarPeriodo();
    }

    public function getPageClasses(): array
    {
        return ['paq-lista'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(new HtmlString('<span>Nuevo<span class="max-sm:hidden"> paquete</span></span>'))
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function getSubheading(): string
    {
        $conteos = $this->conteos();

        $cantidad = $this->activeTab === 'vencidos'
            ? Formato::cantidad($conteos['vencidos'], 'paquete vencido', 'paquetes vencidos')
            : Formato::cantidad($conteos['todos'], 'paquete', 'paquetes');

        return $cantidad.match ($this->periodo()) {
            Periodo::EstaSemana      => ' de esta semana',
            Periodo::EsteMes         => ' de este mes',
            Periodo::UltimosDosMeses => ' de los últimos 2 meses',
            default                  => '',
        };
    }

    /**
     * Todos, por estado y Vencidos (junto a Pendiente, porque son parte de
     * ellos). Los contadores respetan los filtros; se calculan al dibujar porque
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

            if ($estado === EstadoPaquete::Pendiente) {
                $tabs['vencidos'] = Tab::make('Vencidos')
                    ->badge(fn (): string => Formato::entero($this->conteos()['vencidos']))
                    ->badgeColor('danger')
                    // Primero los más atrasados, salvo que se ordene por otra columna
                    ->modifyQueryUsing(fn ($query) => blank($this->getTableSortColumn())
                        ? $query->vencidos()->reorder('vence_at')
                        : $query->vencidos());
            }
        }

        return $tabs;
    }

    /**
     * Un solo recorrido por estado + vencidos, con los mismos filtros de la tabla.
     *
     * @return array<string, int>
     */
    private function conteos(): array
    {
        $clave = (string) json_encode([$this->tableFilters, $this->activeTab]);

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

        // Uno viejo sigue vencido: fuera de su pestaña se cuentan todos, sin importar
        // el periodo, salvo que se hayan escogido fechas a propósito
        $periodo = $this->activeTab === 'vencidos' || $this->periodo() === Periodo::Personalizado ? null : Periodo::Todo;
        $conteos['vencidos'] = $this->consultaFiltrada($periodo)->vencidos()->count();

        return $this->conteos[$clave] = $conteos;
    }

    /**
     * Visibilidad + periodo + vencimiento + vendedor (lo que el usuario ve en la tabla, sin la pestaña).
     *
     * @return Builder<Paquete>
     */
    private function consultaFiltrada(?Periodo $periodo = null): Builder
    {
        $filtros = $this->tableFilters ?? [];
        $query = PaquetesTable::aplicarPeriodo(
            PaqueteResource::getEloquentQuery(),
            $periodo !== null ? ['periodo' => $periodo->value] : (array) ($filtros['periodo'] ?? []),
        );
        $query = PaquetesTable::aplicarVencimiento($query, (array) ($filtros['vence'] ?? []));

        $vendedor = $filtros['vendedor_id']['value'] ?? null;

        if (is_numeric($vendedor)) {
            $query->where('vendedor_id', (int) $vendedor);
        }

        return $query;
    }

    /**
     * Vencidos abre con todo el historial: los más atrasados son justo los que
     * no caben en "Últimos 2 meses". Al salir vuelve el periodo que había. Si
     * se escogieron fechas, se respetan.
     */
    private function ajustarPeriodo(): void
    {
        $periodo = $this->periodo();

        if ($this->activeTab === 'vencidos' && $periodo !== Periodo::Personalizado) {
            $this->periodoAnterior = $periodo->value;
            $this->tableFilters['periodo']['periodo'] = Periodo::Todo->value;

            return;
        }

        if ($this->activeTab !== 'vencidos' && $this->periodoAnterior !== null) {
            if ($periodo === Periodo::Todo) {
                $this->tableFilters['periodo']['periodo'] = $this->periodoAnterior;
            }

            $this->periodoAnterior = null;
        }
    }

    /**
     * Si la lista está con todas las fechas porque se entró a Vencidos.
     */
    public function abrioElPeriodo(): bool
    {
        return $this->periodoAnterior !== null && $this->periodo() === Periodo::Todo;
    }

    private function periodo(): Periodo
    {
        $periodo = data_get($this->tableFilters, 'periodo.periodo');

        return Periodo::tryFrom(is_string($periodo) ? $periodo : '') ?? PaquetesTable::PERIODO_PREDETERMINADO;
    }
}
