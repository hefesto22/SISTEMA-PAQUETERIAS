<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Schemas;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Paquetes\Actions\DiasGraciaAction;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Support\FichaPaquete;
use App\Support\Formato;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Illuminate\Support\HtmlString;

/**
 * Ficha del paquete: en qué paso va, cuánto es, de quién es y todo lo que ha
 * pasado con él. Los textos salen de FichaPaquete.
 */
class PaqueteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->schema([
                        View::make('filament.paquetes.avance')
                            ->columnSpanFull(),
                        self::resumen()
                            ->columnSpan(['xl' => 2]),
                        self::cliente(),
                        View::make('filament.paquetes.actividad')
                            ->columnSpanFull(),
                    ])
                    ->extraAttributes(['class' => 'paq-ficha'])
                    ->columnSpanFull(),
            ]);
    }

    private static function resumen(): Section
    {
        return Section::make()
            ->schema([
                Grid::make(['default' => 2])
                    ->schema([
                        TextEntry::make('precio')
                            ->label(fn (Paquete $record): string => (new FichaPaquete($record))->etiquetaDelTotal())
                            ->formatStateUsing(fn ($state): string => Formato::lempiras($state))
                            ->extraAttributes(['class' => 'paq-monto']),
                        TextEntry::make('como_va_el_pago')
                            ->label('Cómo va el pago')
                            ->hiddenLabel()
                            ->state(fn (Paquete $record): string => (new FichaPaquete($record))->comoVaElPago()['texto'])
                            ->color(fn (Paquete $record): string => (new FichaPaquete($record))->comoVaElPago()['color'])
                            ->weight(FontWeight::Medium)
                            ->alignEnd(),
                    ])
                    ->extraAttributes(['class' => 'paq-total']),
                Grid::make(['default' => 2, 'sm' => 3])
                    ->schema([
                        TextEntry::make('cantidad_prendas')
                            ->label('Contenido')
                            ->formatStateUsing(fn ($state): string => Formato::cantidad((int) $state, 'prenda', 'prendas'))
                            ->weight(FontWeight::Medium)
                            ->belowContent(fn (Paquete $record): string => $record->descripcion ?? 'Sin descripción')
                            ->columnSpan(['default' => 2, 'sm' => 1]),
                        TextEntry::make('vence_at')
                            ->label(fn (Paquete $record): string => (new FichaPaquete($record))->etiquetaDelVencimiento())
                            ->formatStateUsing(fn (Paquete $record): HtmlString => self::fecha($record->vence_at))
                            ->weight(FontWeight::Medium)
                            ->belowContent(fn (Paquete $record): array => [
                                (new FichaPaquete($record))->plazo(),
                                DiasGraciaAction::make()
                                    ->label('Dar más días de gracia')
                                    ->icon(null)
                                    ->color('info')
                                    ->link(),
                            ]),
                        TextEntry::make('created_at')
                            ->label('Creado')
                            ->formatStateUsing(fn (Paquete $record): HtmlString => self::fecha($record->created_at))
                            ->weight(FontWeight::Medium)
                            ->belowContent(fn (Paquete $record): string => (new FichaPaquete($record))->creadoPor()),
                    ])
                    ->extraAttributes(['class' => 'paq-datos']),
            ])
            ->extraAttributes(['class' => 'paq-resumen']);
    }

    private static function cliente(): Section
    {
        return Section::make()
            ->schema([
                View::make('filament.paquetes.cliente'),
                TextEntry::make('telefono')
                    ->label('Teléfono')
                    ->state(fn (Paquete $record): ?string => (new FichaPaquete($record))->cliente()?->telefonoPrincipal?->numero)
                    ->formatStateUsing(fn (?string $state): string => ClienteTelefono::formatear($state))
                    ->placeholder('Sin teléfono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->alignEnd()
                    ->inlineLabel(),
                TextEntry::make('vendedor.name')
                    ->label('Lo atiende')
                    ->placeholder('Sin asignar')
                    ->weight(FontWeight::Medium)
                    ->alignEnd()
                    ->inlineLabel(),
                Actions::make([
                    Action::make('verCliente')
                        ->label('Ver cliente y sus paquetes')
                        ->color('gray')
                        ->size(Size::Large)
                        ->url(fn (Paquete $record): string => ClienteResource::getUrl('view', ['record' => $record->cliente_id])),
                ])
                    ->fullWidth(),
            ])
            ->extraAttributes(['class' => 'paq-cliente']);
    }

    /**
     * "10 de enero de 2027", o "10 ene 2027" en el teléfono, donde no cabe.
     */
    private static function fecha(?CarbonInterface $fecha): HtmlString
    {
        return new HtmlString(sprintf(
            '<span class="sm:hidden">%s</span><span class="hidden sm:inline">%s</span>',
            Formato::fechaCorta($fecha).' '.$fecha?->year,
            Formato::fechaLarga($fecha),
        ));
    }
}
