<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Pages;

use App\Enums\EstadoPaquete;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Support\Formato;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClientes extends ListRecords
{
    protected static string $resource = ClienteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo cliente'),
        ];
    }

    /**
     * "5,473 clientes · 2,022 con pedidos · 3,451 sin pedidos · 329 con deuda".
     */
    public function getSubheading(): string
    {
        $base = ClienteResource::getEloquentQuery();

        $total = (clone $base)->count();
        $conPedidos = (clone $base)->whereHas('paquetes')->count();
        $conDeuda = (clone $base)
            ->whereHas('paquetes', fn ($paquetes) => $paquetes->where('estado', EstadoPaquete::Pendiente))
            ->count();

        return implode(' · ', [
            Formato::entero($total).' clientes',
            Formato::entero($conPedidos).' con pedidos',
            Formato::entero($total - $conPedidos).' sin pedidos',
            Formato::entero($conDeuda).' con deuda',
        ]);
    }
}
