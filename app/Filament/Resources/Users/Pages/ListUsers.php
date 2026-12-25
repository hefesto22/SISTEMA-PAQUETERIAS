<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo usuario')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    /**
     * Todos · Admins · Vendedores, como en el sistema de referencia.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $admins = [Utils::getSuperAdminName(), User::ROL_ADMIN];

        return [
            'todos'  => Tab::make('Todos'),
            'admins' => Tab::make('Admins')
                ->modifyQueryUsing(fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereIn('name', $admins))),
            'vendedores' => Tab::make('Vendedores')
                ->modifyQueryUsing(fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', User::ROL_VENDEDOR))),
        ];
    }
}
