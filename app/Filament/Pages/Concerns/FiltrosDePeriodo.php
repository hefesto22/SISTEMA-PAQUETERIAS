<?php

declare(strict_types=1);

namespace App\Filament\Pages\Concerns;

use App\Enums\Periodo;
use App\Models\User;
use App\Services\IndicadoresPaqueteria;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * Filtro de periodo (botones, como en el sistema de referencia) y de
 * vendedor para las páginas de indicadores. El vendedor solo lo ve
 * administración: una vendedora siempre ve lo suyo.
 */
trait FiltrosDePeriodo
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                ToggleButtons::make('periodo')
                    ->hiddenLabel()
                    ->options(Periodo::opciones())
                    ->default($this->periodoPredeterminado()->value)
                    ->inline()
                    ->columnSpanFull(),
                Grid::make(['md' => 2])
                    ->schema([
                        DatePicker::make('desde')
                            ->label('Desde')
                            ->displayFormat('d/m/Y')
                            ->native(false)
                            ->maxDate(today()),
                        DatePicker::make('hasta')
                            ->label('Hasta')
                            ->displayFormat('d/m/Y')
                            ->native(false)
                            ->maxDate(today()),
                    ])
                    ->visible(fn (Get $get): bool => $get('periodo') === Periodo::Personalizado->value)
                    ->columnSpanFull(),
                Select::make('vendedor_id')
                    ->hiddenLabel()
                    ->placeholder('Todos los vendedores')
                    ->options(fn (): array => User::query()
                        ->whereHas('roles', fn ($roles) => $roles->where('name', User::ROL_VENDEDOR))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->native(false)
                    ->hidden(fn (): bool => $this->usuarioActual()->veSoloLoSuyo())
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Inicio y Métricas abren en "Este mes"; Pagos, en "Todo".
     */
    protected function periodoPredeterminado(): Periodo
    {
        return Periodo::EsteMes;
    }

    protected function indicadores(): IndicadoresPaqueteria
    {
        return IndicadoresPaqueteria::desdeFiltros($this->usuarioActual(), $this->filters, $this->periodoPredeterminado());
    }

    protected function usuarioActual(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
