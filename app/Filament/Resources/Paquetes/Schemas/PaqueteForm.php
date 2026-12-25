<?php

declare(strict_types=1);

namespace App\Filament\Resources\Paquetes\Schemas;

use App\Models\Cliente;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class PaqueteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('cliente_id')
                            ->label('Cliente')
                            ->placeholder('Buscar cliente…')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => self::buscarClientes($search))
                            ->getOptionLabelUsing(fn ($value): ?string => self::etiquetaCliente($value))
                            // Al venir desde la ficha del cliente: ?cliente_id=123
                            ->default(fn (): ?int => request()->integer('cliente_id') ?: null)
                            ->required()
                            // El vendedor del paquete es el del cliente (o la vendedora que lo crea)
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                        ...self::camposDelPaquete(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Campos propios del paquete (sin cliente). Se reutilizan al crear
     * un paquete desde la ficha del cliente.
     *
     * @return list<Component>
     */
    public static function camposDelPaquete(): array
    {
        $diasBase = Paquete::diasBaseVencimiento();

        return [
            Textarea::make('descripcion')
                ->label('Descripción')
                ->placeholder('Descripción del paquete (opcional)')
                ->rows(3)
                ->columnSpanFull(),
            TextInput::make('precio')
                ->label('Precio (L.)')
                ->prefix('L.')
                ->numeric()
                ->minValue(0.01)
                ->step(0.01)
                ->required(),
            TextInput::make('cantidad_prendas')
                ->label('Cantidad de prendas')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->default(1)
                ->required(),
            TextInput::make('dias_gracia')
                ->label('Días de gracia')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->maxValue(365)
                ->default(0)
                ->required()
                ->suffix('días')
                // Como en el sistema de referencia: la gracia solo se cambia mientras esté pendiente
                ->disabled(fn (?Paquete $record): bool => $record !== null && ! $record->puedeEditarGracia())
                ->helperText(fn (?Paquete $record): string => $record !== null && ! $record->puedeEditarGracia()
                    ? 'La gracia solo se puede modificar mientras el paquete esté pendiente.'
                    : "Días adicionales antes de que el paquete se considere vencido (base: {$diasBase} días)."),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    private static function buscarClientes(string $search): array
    {
        return Cliente::query()
            ->visiblePara(self::usuario())
            ->buscar($search)
            ->with('telefonoPrincipal')
            ->orderBy('nombre')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (Cliente $cliente): array => [$cliente->getKey() => self::formatoOpcion($cliente)])
            ->all();
    }

    private static function etiquetaCliente(mixed $value): ?string
    {
        $cliente = Cliente::query()->with('telefonoPrincipal')->find($value);

        return $cliente instanceof Cliente ? self::formatoOpcion($cliente) : null;
    }

    private static function formatoOpcion(Cliente $cliente): string
    {
        $telefono = $cliente->telefonoPrincipal?->numero;

        return $telefono !== null
            ? "{$cliente->nombre} · ".ClienteTelefono::formatear($telefono)
            : $cliente->nombre;
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
