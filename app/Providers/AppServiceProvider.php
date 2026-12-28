<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\ClienteTelefono;
use App\Policies\ActivityPolicy;
use App\WhatsApp\CanalSimulado;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\Meta\CanalMeta;
use App\WhatsApp\Meta\ClienteMeta;
use App\WhatsApp\Meta\PlantillasDeMeta;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un canal mal escrito falla en vez de quedarse simulando en silencio
        $this->app->singleton(CanalWhatsApp::class, fn (): CanalWhatsApp => match ($canal = config()->string('paqueteria.whatsapp.canal')) {
            'simulado'      => new CanalSimulado,
            'meta', 'kapso' => $this->app->make(CanalMeta::class),
            default         => throw new InvalidArgumentException("Canal de WhatsApp desconocido: {$canal}"),
        });

        $this->app->bind(ClienteMeta::class, fn (): ClienteMeta => new ClienteMeta(
            token: $this->whatsapp('token'),
            version: $this->whatsapp('version'),
            porKapso: $this->porKapso(),
        ));

        $this->app->bind(CanalMeta::class, fn (): CanalMeta => new CanalMeta(
            cliente: $this->app->make(ClienteMeta::class),
            numeroGeneral: $this->whatsapp('numero_id'),
            idioma: $this->whatsapp('idioma'),
            soloA: ClienteTelefono::listaInternacional(config()->string('paqueteria.whatsapp.solo_a')),
            enProduccion: $this->app->isProduction(),
            soloTexto: $this->porKapso() && config()->boolean('paqueteria.whatsapp.kapso.pruebas'),
        ));

        $this->app->bind(PlantillasDeMeta::class, fn (): PlantillasDeMeta => new PlantillasDeMeta(
            cliente: $this->app->make(ClienteMeta::class),
            cuenta: $this->whatsapp('cuenta_id'),
            idioma: $this->whatsapp('idioma'),
        ));
    }

    /**
     * Un ajuste de la conexión en uso: la directa con Meta o la de Kapso.
     */
    private function whatsapp(string $ajuste): string
    {
        return config()->string('paqueteria.whatsapp.'.($this->porKapso() ? 'kapso' : 'meta').'.'.$ajuste);
    }

    private function porKapso(): bool
    {
        return config()->string('paqueteria.whatsapp.canal') === 'kapso';
    }

    public function boot(): void
    {
        // ─── Localización global ────────────────────────────────────────
        // Carbon usa el locale para diffForHumans, translatedFormat, etc.
        // Sin esto, las fechas mostrarán "Monday April 26 2026" en vez
        // de "lunes 26 de abril de 2026".
        $locale = (string) config('app.locale', 'es');
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        // setlocale() afecta a strftime() y formatos del sistema PHP.
        // Útil cuando código legacy usa estas funciones.
        @setlocale(LC_TIME, 'es_HN.UTF-8', 'es_ES.UTF-8', 'es_ES', 'es');
        @setlocale(LC_MONETARY, 'es_HN.UTF-8', 'es_ES.UTF-8', 'es_ES', 'es');

        // ─── Filament: forzar locale español al renderizar el panel ─────
        // Garantiza que mensajes, validaciones y acciones de Filament
        // siempre estén en español, sin importar el header Accept-Language
        // del browser del usuario.
        FilamentView::registerRenderHook(
            'panels::body.start',
            fn (): string => '',
        );
        // El locale se setea automáticamente al servir Filament.
        Filament::serving(function (): void {
            app()->setLocale((string) config('app.locale', 'es'));
        });

        // Laravel solo encuentra sola la política de los modelos de App\Models, y
        // Filament deja entrar a cualquiera a un recurso que no tiene política
        Gate::policy(Activity::class, ActivityPolicy::class);

        // Los listeners de app/Listeners se registran solos (Laravel los descubre por
        // el tipo de su handle()): registrarlos aquí también los ejecuta dos veces.
    }
}
