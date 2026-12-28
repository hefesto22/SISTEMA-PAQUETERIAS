<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\BrandingSetting;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

use Filament\Tables\View\TablesRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Openplain\FilamentShadcnTheme\Color as ShadcnColor;
use Throwable;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // Path '/' = panel en la raíz. URLs limpias: /, /login, /dashboard, /users.
            // El sistema es 100% panel admin, sin frontend público (decisión de la plantilla).
            ->path('/')
            ->login()
            ->profile()
            // ── Branding dinámico desde BrandingSetting ─────────────────────
            // Cada proyecto que herede la plantilla configura su logo,
            // favicon y color desde el panel sin tocar código.
            ->brandName(fn (): string => env('APP_BRAND_NAME', config('app.name', 'Olympo')))
            // Sin logo subido se usa la marca por defecto (resources/views/filament/brand/logo.blade.php)
            ->brandLogo(fn (): string|Htmlable => self::brandingValue('logoUrl') ?? new HtmlString(view('filament.brand.logo')->render()))
            ->darkModeBrandLogo(fn (): string|Htmlable => self::brandingValue('logoUrl') ?? new HtmlString(view('filament.brand.logo')->render()))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn (): ?string => self::brandingValue('faviconUrl'))
            // ── Diseño: tema shadcn (openplain/filament-shadcn-theme) ──
            // Para otro tono cambia ShadcnColor::Default por Blue, Violet, Green, Rose, Red, Orange o Yellow.
            ->colors([
                'primary' => ShadcnColor::Default,
                'gray'    => Color::Neutral,
                'danger'  => Color::Red,
                'info'    => Color::Blue,
                'success' => Color::Green,
                'warning' => Color::Amber,
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->maxContentWidth(Width::Full)
            // Periodo y vendedor junto al buscador de la lista de paquetes
            ->renderHook(
                TablesRenderHook::TOOLBAR_SEARCH_AFTER,
                fn (): View => view('filament.paquetes.barra'),
                scopes: ListPaquetes::class,
            )
            ->sidebarWidth('17rem')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // Menú plano como en el sistema de referencia: Inicio, Clientes, Paquetes,
            // Vencidos, Pagos, Envíos, Métricas y Usuarios; lo técnico va en "Sistema"
            ->navigationGroups([
                'WhatsApp',
                'Sistema',
            ])
            ->navigationItems([
                NavigationItem::make('Vencidos')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->activeIcon(Heroicon::Squares2x2)
                    ->url(fn (): string => PaqueteResource::urlDePestana('vencidos'))
                    ->activeWhen(fn (): bool => original_request()->routeIs(PaqueteResource::getRouteBaseName().'.index')
                        && original_request()->query('tab') === 'vencidos')
                    ->badge(fn (): ?string => ($vencidos = PaqueteResource::cantidadVencidos()) > 0 ? (string) $vencidos : null, color: 'danger')
                    ->visible(fn (): bool => PaqueteResource::canViewAny())
                    ->sort(3),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup('Sistema')
                    ->navigationLabel('Roles y permisos')
                    ->navigationSort(2),
            ])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->sidebarCollapsibleOnDesktop()
            // Navegación sin recargar la página y aviso al salir con cambios sin guardar
            ->spa()
            ->unsavedChangesAlerts();
    }

    /**
     * Lee un atributo del singleton BrandingSetting con tolerancia a errores.
     *
     * Si la migración aún no se ha corrido (por ejemplo, durante el primer
     * `migrate` del setup), evitamos que Filament muera intentando leer
     * la tabla. En ese caso retornamos null y Filament usa su default.
     */
    private static function brandingValue(string $atributo): ?string
    {
        try {
            $valor = BrandingSetting::current()->{$atributo} ?? null;

            return is_string($valor) && $valor !== '' ? $valor : null;
        } catch (Throwable) {
            return null;
        }
    }
}
