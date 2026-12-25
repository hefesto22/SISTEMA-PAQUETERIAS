<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EstadoPaquete;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Models\Cliente;
use App\Support\Formato;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Top 10 clientes del periodo: los que más compraron (sin abandonados),
 * con su vendedor y cuántos paquetes llevan.
 */
class TopClientesWidget extends TableWidget
{
    use UsaIndicadores;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $indicadores = $this->indicadores();

        $delPeriodo = fn (Builder $paquetes): Builder => $indicadores
            ->enPeriodo($paquetes)
            ->where('estado', '<>', EstadoPaquete::Abandonado);

        return $table
            ->heading('Top 10 clientes')
            ->query(fn (): Builder => Cliente::query()
                ->whereHas('paquetes', $delPeriodo)
                ->with('vendedor')
                ->withCount(['paquetes as paquetes_periodo' => $delPeriodo])
                ->withSum(['paquetes as comprado_periodo' => $delPeriodo], 'precio')
                ->orderByDesc('comprado_periodo')
                ->limit(10))
            ->columns([
                Split::make([
                    TextColumn::make('posicion')
                        ->label('#')
                        ->state(fn (Cliente $record): string => $this->posicion($record))
                        ->badge()
                        ->color('gray')
                        ->grow(false),
                    Stack::make([
                        TextColumn::make('nombre')
                            ->label('Cliente')
                            ->color('primary')
                            ->weight(FontWeight::Medium),
                        TextColumn::make('detalle')
                            ->label('')
                            ->state(fn (Cliente $record): string => implode(' · ', array_filter([
                                $record->vendedor?->name,
                                Formato::cantidad((int) $record->getAttribute('paquetes_periodo'), 'paquete', 'paquetes'),
                            ])))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray'),
                    ]),
                    TextColumn::make('comprado_periodo')
                        ->label('Comprado')
                        ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                        ->color('primary')
                        ->weight(FontWeight::SemiBold)
                        ->alignEnd()
                        ->grow(false),
                ]),
            ])
            ->recordUrl(fn (Cliente $record): string => ClienteResource::getUrl('view', ['record' => $record]))
            ->paginated(false)
            ->emptyStateHeading('Sin ventas en este periodo')
            ->emptyStateIcon(Heroicon::OutlinedTrophy);
    }

    /**
     * Lugar en el top (rowIndex() repite el 1 dentro de un Split).
     */
    private function posicion(Cliente $cliente): string
    {
        $registros = $this->getTableRecords();

        if (! $registros instanceof Collection) {
            return '';
        }

        return (string) ((int) $registros->pluck('id')->search($cliente->getKey()) + 1);
    }
}
