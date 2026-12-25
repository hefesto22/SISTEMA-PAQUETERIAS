<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappEnvios;

use App\Filament\Resources\WhatsappEnvios\Pages\ListWhatsappEnvios;
use App\Filament\Resources\WhatsappEnvios\Tables\WhatsappEnviosTable;
use App\Models\User;
use App\Models\WhatsappEnvio;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Envíos: todos los mensajes de WhatsApp, los que salieron y los que no.
 */
class WhatsappEnvioResource extends Resource
{
    protected static ?string $model = WhatsappEnvio::class;

    protected static ?string $slug = 'envios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?string $modelLabel = 'Envío';

    protected static ?string $pluralModelLabel = 'Envíos';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return WhatsappEnviosTable::configure($table);
    }

    /**
     * Una vendedora solo ve los mensajes de sus paquetes.
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();
        $query = parent::getEloquentQuery();

        return $usuario !== null && $usuario->veSoloLoSuyo()
            ? $query->whereIn('id', self::enviosVisibles()->select('id'))
            : $query;
    }

    /**
     * Los mismos envíos, para los contadores de la pantalla.
     *
     * @return Builder<WhatsappEnvio>
     */
    public static function enviosVisibles(): Builder
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return WhatsappEnvio::query()->visiblePara($usuario);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsappEnvios::route('/'),
        ];
    }
}
