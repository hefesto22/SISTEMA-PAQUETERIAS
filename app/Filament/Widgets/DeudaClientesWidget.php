<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EstadoPaquete;
use App\Enums\Periodo;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Models\Cliente;
use App\Models\ClienteTelefono;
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

/**
 * Clientes con paquetes pendientes de cobro, de mayor a menor deuda, con la
 * marca roja de cuántos ya vencieron (como en el sistema de referencia).
 */
class DeudaClientesWidget extends TableWidget
{
    use UsaIndicadores;

    protected int|string|array $columnSpan = 'full';

    protected function periodoPredeterminado(): Periodo
    {
        return Periodo::Todo;
    }

    public function table(Table $table): Table
    {
        $indicadores = $this->indicadores();

        $pendientes = fn (Builder $paquetes): Builder => $indicadores
            ->enPeriodo($paquetes)
            ->where('estado', EstadoPaquete::Pendiente);

        $vencidos = fn (Builder $paquetes): Builder => $indicadores
            ->enPeriodo($paquetes)
            ->vencidos();

        return $table
            ->heading(fn (): string => 'Clientes ('.Formato::entero($indicadores->deudaDelPeriodo()['clientes']).')')
            ->query(fn (): Builder => Cliente::query()
                ->whereHas('paquetes', $pendientes)
                ->with(['telefonoPrincipal', 'vendedor'])
                ->withCount(['paquetes as pendientes' => $pendientes])
                ->withSum(['paquetes as deuda' => $pendientes], 'precio')
                ->withCount(['paquetes as vencidos' => $vencidos])
                ->withSum(['paquetes as vencido' => $vencidos], 'precio'))
            ->defaultSort('deuda', 'desc')
            ->columns([
                Split::make([
                    TextColumn::make('inicial')
                        ->label('')
                        ->state(fn (Cliente $record): string => mb_strtoupper(mb_substr(trim($record->nombre), 0, 1)) ?: '?')
                        ->badge()
                        ->color('gray')
                        ->grow(false),
                    Stack::make([
                        TextColumn::make('nombre')
                            ->label('Cliente')
                            ->weight(FontWeight::SemiBold)
                            ->searchable(query: fn ($query, string $search) => $query->buscar($search))
                            ->sortable(),
                        TextColumn::make('vendedor.name')
                            ->label('Vendedor')
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->placeholder('Sin vendedor'),
                        Split::make([
                            TextColumn::make('deuda')
                                ->label('Debe')
                                ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                                ->weight(FontWeight::Bold)
                                ->grow(false)
                                ->sortable(),
                            TextColumn::make('pendientes')
                                ->label('Pendientes')
                                ->formatStateUsing(fn ($state): string => '· '.Formato::cantidad((int) $state, 'pendiente', 'pendientes'))
                                ->size(TextSize::ExtraSmall)
                                ->color('gray')
                                ->sortable(),
                        ]),
                        TextColumn::make('vencido')
                            ->label('Vencido')
                            ->state(fn (Cliente $record): ?string => (int) $record->getAttribute('vencidos') > 0
                                ? mb_strtoupper(Formato::cantidad((int) $record->getAttribute('vencidos'), 'vencido', 'vencidos'))
                                    .' · '.Formato::lempiras($record->getAttribute('vencido'))
                                : null)
                            ->badge()
                            ->color('danger')
                            ->icon(Heroicon::OutlinedExclamationTriangle)
                            ->sortable(),
                    ])->space(1),
                    TextColumn::make('telefonoPrincipal.numero')
                        ->label('Teléfono')
                        ->formatStateUsing(fn (?string $state): string => ClienteTelefono::formatear($state))
                        ->icon(Heroicon::OutlinedPhone)
                        ->size(TextSize::Small)
                        ->color('gray')
                        ->copyable()
                        ->copyMessage('Teléfono copiado')
                        ->alignEnd()
                        ->grow(false)
                        ->visibleFrom('md'),
                ])->from('sm'),
            ])
            ->recordClasses(fn (Cliente $record): ?string => (int) $record->getAttribute('vencidos') > 0
                ? 'border-s-4 border-s-danger-500'
                : null)
            ->recordUrl(fn (Cliente $record): string => ClienteResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nadie debe')
            ->emptyStateDescription('No hay paquetes pendientes de pago en este periodo.')
            ->emptyStateIcon(Heroicon::OutlinedFaceSmile);
    }
}
