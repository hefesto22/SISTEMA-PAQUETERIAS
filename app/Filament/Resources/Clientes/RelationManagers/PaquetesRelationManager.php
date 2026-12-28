<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\RelationManagers;

use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\Paquetes\Schemas\PaqueteForm;
use App\Filament\Resources\Paquetes\Tables\PaquetesTable;
use App\Models\Paquete;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * Paquetes del cliente, dentro de su ficha. Desde aquí se crea un paquete
 * con el cliente ya elegido.
 */
class PaquetesRelationManager extends RelationManager
{
    protected static string $relationship = 'paquetes';

    protected static ?string $title = 'Paquetes';

    protected static ?string $modelLabel = 'paquete';

    protected static ?string $pluralModelLabel = 'paquetes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(PaqueteForm::camposDelPaquete())
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('codigo')
            ->modifyQueryUsing(fn ($query) => PaquetesTable::conRelaciones($query))
            ->columns(PaquetesTable::columnas(deUnCliente: true))
            ->extraAttributes(['class' => 'paq-tabla'])
            ->recordClasses(fn (Paquete $record): ?string => PaquetesTable::clasesDeFila($record))
            ->recordUrl(fn (Paquete $record): string => PaqueteResource::getUrl('view', ['record' => $record]))
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Nuevo paquete')
                    ->icon(Heroicon::OutlinedPlus)
                    ->mutateDataUsing(function (array $data): array {
                        /** @var User $usuario */
                        $usuario = Auth::user();

                        if ($usuario->veSoloLoSuyo()) {
                            $data['vendedor_id'] = $usuario->id;
                        }

                        return $data;
                    }),
            ])
            ->recordActions(PaquetesTable::acciones())
            ->emptyStateHeading('Este cliente todavía no tiene paquetes');
    }
}
