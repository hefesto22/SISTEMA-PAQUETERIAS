<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Resources\Users\Actions\ConexionWhatsAppAction;
use App\Models\ClienteTelefono;
use App\Models\User;
use App\Services\AvisosWhatsApp;
use App\Support\Formato;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Los números de WhatsApp desde donde salen los avisos. Administración ve
 * los de todos; una vendedora, solo el suyo.
 */
class NumerosDeWhatsApp extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'numeros-whatsapp';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?int $navigationSort = 0;

    public static function getNavigationGroup(): string
    {
        return 'WhatsApp';
    }

    public static function getNavigationLabel(): string
    {
        return self::usuario()?->esAdministrador() === true ? 'Números' : 'Mi WhatsApp';
    }

    public static function canAccess(): bool
    {
        return self::usuario() !== null;
    }

    public function getTitle(): string|Htmlable
    {
        return self::usuario()?->esAdministrador() === true ? 'Números de WhatsApp' : 'Mi WhatsApp';
    }

    public function getSubheading(): string
    {
        if (app(AvisosWhatsApp::class)->esSimulado()) {
            return 'Modo de prueba: conectar un número aquí todavía no lo enlaza con WhatsApp.';
        }

        return self::usuario()?->esAdministrador() === true
            ? 'Mientras un vendedor no tenga su número autorizado en Meta, sus avisos salen del número general.'
            : 'Mientras tu número no esté conectado, los avisos de tus paquetes salen del número general.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => self::usuarios())
            ->columns([
                TextColumn::make('name')
                    ->label('Usuario')
                    // Una vendedora solo se ve a ella: sin esto el botón no cabe en el teléfono
                    ->visible(fn (): bool => self::usuario()?->esAdministrador() === true)
                    ->weight(FontWeight::SemiBold)
                    ->searchable(),
                TextColumn::make('whatsapp.telefono')
                    ->label('Número')
                    ->formatStateUsing(fn (string $state): string => ClienteTelefono::formatear($state))
                    ->placeholder('—'),
                TextColumn::make('conexion')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (User $record): string => $record->estadoWhatsApp())
                    ->color(fn (User $record): string => $record->whatsapp?->estaConectado() === true ? 'success' : 'gray'),
                TextColumn::make('whatsapp.conectado_at')
                    ->label('Desde')
                    ->state(fn (User $record): ?string => $record->whatsapp?->estaConectado() === true
                        ? Formato::fechaLarga($record->whatsapp->conectado_at)
                        : null)
                    ->placeholder('—')
                    ->color('gray')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                ConexionWhatsAppAction::conectar(),
                ConexionWhatsAppAction::desconectar(),
            ])
            ->searchable(self::usuario()?->esAdministrador() === true)
            ->paginated(self::usuario()?->esAdministrador() === true)
            ->defaultSort('name');
    }

    /**
     * @return Builder<User>
     */
    private static function usuarios(): Builder
    {
        $usuario = self::usuario();
        $query = User::query()->with('whatsapp');

        // Administración ve a quienes venden, más ella misma
        return $usuario?->esAdministrador() === true
            ? $query->where('is_active', true)->where(fn ($usuarios) => $usuarios
                ->whereKey($usuario->getKey())
                ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', [User::ROL_ADMIN, User::ROL_VENDEDOR])))
            : $query->whereKey($usuario?->getKey());
    }

    private static function usuario(): ?User
    {
        $usuario = Auth::user();

        return $usuario instanceof User ? $usuario : null;
    }
}
