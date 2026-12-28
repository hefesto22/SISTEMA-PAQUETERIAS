<?php

declare(strict_types=1);

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPlantillaMeta;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappPlantilla;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\Meta\PlantillasDeMeta;
use App\WhatsApp\Meta\TextoMeta;
use Database\Seeders\WhatsappSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed(WhatsappSeeder::class);

    config([
        'app.name'                             => 'Tienda',
        'paqueteria.whatsapp.canal'            => 'kapso',
        'paqueteria.whatsapp.solo_a'           => '9487-2194',
        'paqueteria.whatsapp.kapso.token'      => 'clave-de-prueba',
        'paqueteria.whatsapp.kapso.numero_id'  => '111',
        'paqueteria.whatsapp.kapso.cuenta_id'  => '222',
        'paqueteria.whatsapp.kapso.app_secret' => 'secreto',
        'paqueteria.whatsapp.kapso.version'    => 'v24.0',
        'paqueteria.whatsapp.kapso.idioma'     => 'es',
        'paqueteria.whatsapp.kapso.pruebas'    => false,
    ]);
});

function usarNumeroDePrueba(): void
{
    config(['paqueteria.whatsapp.kapso.pruebas' => true]);
    app()->forgetInstance(CanalWhatsApp::class);
}

function plantillaAprobada(string $clave): WhatsappPlantilla
{
    $plantilla = WhatsappPlantilla::query()->where('clave', $clave)->sole();
    $plantilla->update([
        'meta_id'     => '999',
        'meta_estado' => EstadoPlantillaMeta::Aprobada,
        'meta_cuerpo' => TextoMeta::cuerpo($plantilla->cuerpo),
    ]);

    return $plantilla;
}

function envioPorKapso(): WhatsappEnvio
{
    $cliente = Cliente::factory()->create(['nombre' => 'María López']);
    $cliente->telefonos()->create(['numero' => '94872194', 'es_principal' => true]);

    return Paquete::factory()->for($cliente)->create()->envios()->sole();
}

/**
 * @return TestResponse<Response>
 */
function avisoDeKapso(string $cabecera, string $firma, string $cuerpo): TestResponse
{
    return test()->call('POST', '/webhooks/whatsapp', server: [
        'CONTENT_TYPE' => 'application/json',
        $cabecera      => $firma,
    ], content: $cuerpo);
}

test('por Kapso sale la misma plantilla, con la clave de Kapso', function (): void {
    plantillaAprobada(WhatsappPlantilla::PAQUETE_LISTO);
    Http::fake(['api.kapso.ai/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    expect(envioPorKapso()->externo_id)->toBe('wamid.1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.kapso.ai/meta/whatsapp/v24.0/111/messages'
        && $request->hasHeader('X-API-Key', 'clave-de-prueba')
        && ! $request->hasHeader('Authorization')
        && $request['type'] === 'template'
        && $request['template']['name'] === WhatsappPlantilla::PAQUETE_LISTO);
});

test('con el número de prueba manda texto y no necesita plantillas aprobadas', function (): void {
    usarNumeroDePrueba();
    Http::fake(['api.kapso.ai/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    $envio = envioPorKapso();

    expect($envio->estado)->toBe(EstadoEnvio::Enviado);
    Http::assertSent(fn (Request $request): bool => $request['type'] === 'text'
        && $request['text']['body'] === $envio->mensaje
        && ! isset($request['template']));
});

test('los errores de Kapso se explican en español', function (int $http, array $respuesta, string $esperado): void {
    usarNumeroDePrueba();
    Http::fake(['api.kapso.ai/*' => Http::response($respuesta, $http)]);

    expect(envioPorKapso()->error)->toContain($esperado);
})->with([
    'clave mala'         => [401, ['error' => ['message' => 'Unauthorized', 'code' => 401]], 'La clave de Kapso no es válida'],
    'sin saldo'          => [402, ['error' => 'No credits', 'code' => 'insufficient_credits'], 'Kapso no pudo cobrar'],
    'número inexistente' => [404, ['error' => ['message' => 'Not found', 'code' => 404]], 'Kapso no encuentra ese número'],
    'prueba sin activar' => [422, ['error' => 'Active sandbox session required to send messages.'], 'no tiene activa la prueba de Kapso'],
    'otro rechazo'       => [422, ['error' => 'Algo más', 'code' => 'otro'], 'Kapso rechazó el mensaje: Algo más'],
    'error de WhatsApp'  => [400, ['error' => ['message' => 'x', 'code' => 131026]], 'el número no tiene WhatsApp'],
    'pasajero'           => [409, ['error' => 'Message in flight'], 'No se pudo conectar con WhatsApp después de varios intentos'],
    'muy rápido'         => [429, ['error' => 'Rate limit'], 'No se pudo conectar con WhatsApp después de varios intentos'],
    'caído'              => [503, ['error' => 'Unavailable'], 'No se pudo conectar con WhatsApp después de varios intentos'],
]);

test('acepta los avisos firmados por Kapso y rechaza los demás', function (): void {
    usarNumeroDePrueba();
    Http::fake(['api.kapso.ai/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $envio = envioPorKapso();
    $cuerpo = (string) json_encode(['entry' => [['changes' => [['field' => 'messages', 'value' => [
        'statuses' => [['id' => 'wamid.1', 'status' => 'read', 'timestamp' => '1798232400']],
    ]]]]]]);
    $firma = hash_hmac('sha256', $cuerpo, 'secreto');

    avisoDeKapso('HTTP_X_WEBHOOK_SIGNATURE', 'falsa', $cuerpo)->assertForbidden();
    avisoDeKapso('HTTP_X_HUB_SIGNATURE_256', "sha256={$firma}", $cuerpo)->assertForbidden();
    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Enviado);

    avisoDeKapso('HTTP_X_WEBHOOK_SIGNATURE', $firma, $cuerpo)->assertOk();
    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Leido);

    config(['paqueteria.whatsapp.kapso.app_secret' => '']);
    avisoDeKapso('HTTP_X_WEBHOOK_SIGNATURE', hash_hmac('sha256', $cuerpo, ''), $cuerpo)->assertForbidden();
});

test('una plantilla cambiada se actualiza como lo pide Kapso', function (): void {
    WhatsappPlantilla::query()->where('clave', '<>', WhatsappPlantilla::PAQUETE_PAGADO)->update(['activa' => false]);
    $plantilla = plantillaAprobada(WhatsappPlantilla::PAQUETE_PAGADO);
    $aprobado = $plantilla->meta_cuerpo;
    $plantilla->update(['cuerpo' => 'Pago recibido, {{cliente.nombre}}. Gracias.']);

    Http::fake(fn (Request $request) => $request->method() === 'GET'
        ? Http::response(['data' => [[
            'id'         => '999', 'name' => $plantilla->clave, 'language' => 'es', 'status' => 'APPROVED',
            'components' => [['type' => 'BODY', 'text' => $aprobado]],
        ]]])
        : Http::response(['id' => '999', 'status' => 'PENDING']));

    app(PlantillasDeMeta::class)->sincronizar();

    expect($plantilla->refresh()->meta_estado)->toBe(EstadoPlantillaMeta::Pendiente);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api.kapso.ai/meta/whatsapp/v24.0/222/message_templates?hsm_id=999'
        && $request['name'] === $plantilla->clave
        && $request['components'][0]['text'] === 'Pago recibido, {{cliente_nombre}}. Gracias.');
});

test('el comando de prueba manda un mensaje con datos inventados', function (): void {
    usarNumeroDePrueba();
    Http::fake(['api.kapso.ai/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    $this->artisan('whatsapp:probar', ['telefono' => '9487-2194'])
        ->expectsOutputToContain('Enviado a +504 9487-2194')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request['to'] === '50494872194'
        && str_contains($request['text']['body'], 'PKG-000125'));
    expect(WhatsappEnvio::query()->count())->toBe(0);
});

test('el comando de prueba explica por qué no pudo', function (Closure $preparar, string $telefono, string $esperado): void {
    usarNumeroDePrueba();
    $preparar();
    Http::fake();

    $this->artisan('whatsapp:probar', ['telefono' => $telefono])->expectsOutputToContain($esperado)->assertFailed();
    Http::assertNothingSent();
})->with([
    'simulado'         => [fn () => config(['paqueteria.whatsapp.canal' => 'simulado']), '94872194', 'está en "simulado"'],
    'número malo'      => [fn () => null, '123', 'Escribe un número válido'],
    'no permitido'     => [fn () => null, '99999999', 'no está en WHATSAPP_SOLO_A'],
    'sin clave'        => [fn () => config(['paqueteria.whatsapp.kapso.token' => '']), '94872194', 'WHATSAPP_KAPSO_TOKEN'],
    'sin número_id'    => [fn () => config(['paqueteria.whatsapp.kapso.numero_id' => '']), '94872194', 'WHATSAPP_KAPSO_NUMERO_ID'],
    'sin la plantilla' => [fn () => WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_LISTO)->update(['clave' => 'otra']), '94872194', 'Falta la plantilla'],
]);
