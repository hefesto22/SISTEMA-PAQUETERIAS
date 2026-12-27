<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Filament v5 toma control de "/" porque el panel está configurado con
| ->path('/') en AdminPanelProvider. NO definir aquí Route::get('/') —
| Filament lo perderá si la ruta web tiene mayor prioridad.
|
| Este archivo queda disponible para rutas custom adicionales (webhooks,
| callbacks OAuth, endpoints públicos puntuales) que NO conflictúen con
| las rutas de Filament.
|
| Las rutas internas del panel (/login, /dashboard, /users, /shield/roles,
| /horizon, etc.) las gestiona Filament automáticamente.
*/

use App\Http\Controllers\WebhookWhatsAppController;
use Illuminate\Support\Facades\Route;

// Avisos de Meta sobre los mensajes de WhatsApp (se autentica con su firma)
Route::controller(WebhookWhatsAppController::class)
    ->withoutMiddleware('web')
    ->group(function (): void {
        Route::get('webhooks/whatsapp', 'verificar');
        Route::post('webhooks/whatsapp', 'recibir');
    });
