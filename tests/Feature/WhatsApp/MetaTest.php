<?php

declare(strict_types=1);

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPlantillaMeta;
use App\Filament\Pages\NumerosDeWhatsApp;
use App\Filament\Resources\WhatsappPlantillas\Pages\ManageWhatsappPlantillas;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappNumero;
use App\Models\WhatsappPlantilla;
use App\Services\AvisosWhatsApp;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\Meta\TextoMeta;
use Database\Seeders\WhatsappSeeder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request as Psr7Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed(WhatsappSeeder::class);

    config([
        'app.name'                            => 'Tienda',
        'paqueteria.whatsapp.canal'           => 'meta',
        'paqueteria.whatsapp.solo_a'          => '9487-2194',
        'paqueteria.whatsapp.meta.token'      => 'token-de-prueba',
        'paqueteria.whatsapp.meta.numero_id'  => '111',
        'paqueteria.whatsapp.meta.cuenta_id'  => '222',
        'paqueteria.whatsapp.meta.app_secret' => 'secreto',
        'paqueteria.whatsapp.meta.version'    => 'v25.0',
        'paqueteria.whatsapp.meta.idioma'     => 'es',
    ]);
});

function aprobarPlantillas(): void
{
    WhatsappPlantilla::query()->get()->each(fn (WhatsappPlantilla $plantilla) => $plantilla->update([
        'meta_id'     => "plantilla-{$plantilla->id}",
        'meta_estado' => EstadoPlantillaMeta::Aprobada,
        'meta_cuerpo' => TextoMeta::cuerpo($plantilla->cuerpo),
    ]));
}

function envioPorMeta(string $telefono = '94872194', ?User $vendedora = null): WhatsappEnvio
{
    $cliente = Cliente::factory()->when($vendedora !== null, fn ($clientes) => $clientes->deVendedor($vendedora))
        ->create(['nombre' => "María\n López"]);
    $cliente->telefonos()->create(['numero' => $telefono, 'es_principal' => true]);

    return Paquete::factory()->for($cliente)->create(['precio' => 1250])->envios()->sole();
}

/**
 * @return array<string, mixed>
 */
function errorDeMeta(int $codigo, int $http = 400): array
{
    return ['graph.facebook.com/*' => Http::response(['error' => ['code' => $codigo, 'message' => 'detalle de Meta']], $http)];
}

/**
 * @param array<string, mixed> $valor
 *
 * @return TestResponse<Response>
 */
function avisoDeMeta(string $campo, array $valor, ?string $firma = null): TestResponse
{
    $cuerpo = (string) json_encode(['entry' => [['changes' => [['field' => $campo, 'value' => $valor]]]]]);

    return test()->call('POST', '/webhooks/whatsapp', server: [
        'CONTENT_TYPE'             => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $firma ?? 'sha256='.hash_hmac('sha256', $cuerpo, 'secreto'),
    ], content: $cuerpo);
}

/**
 * @param array<string, mixed> $extra
 */
function estadoDeMensaje(string $estado, array $extra = []): void
{
    avisoDeMeta('messages', ['statuses' => [['id' => 'wamid.1', 'status' => $estado, 'timestamp' => '1798232400', ...$extra]]])->assertOk();
}

test('manda la plantilla aprobada con sus variables', function (): void {
    aprobarPlantillas();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

    $envio = envioPorMeta();

    expect($envio->estado)->toBe(EstadoEnvio::Enviado)
        ->and($envio->externo_id)->toBe('wamid.1')
        ->and($envio->simulado)->toBeFalse();

    Http::assertSent(function (Request $request) use ($envio): bool {
        $parametros = array_column($request['template']['components'][0]['parameters'], 'text', 'parameter_name');

        return $request->url() === 'https://graph.facebook.com/v25.0/111/messages'
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba')
            && $request['to'] === '50494872194'
            && $request['template']['name'] === WhatsappPlantilla::PAQUETE_LISTO
            && $request['template']['language'] === ['code' => 'es']
            && $parametros['cliente_nombre'] === 'María López'
            && $parametros['paquete_codigo'] === $envio->paquete?->codigo
            && $parametros['paquete_precio'] === 'L 1,250.00'
            && ! array_key_exists('negocio_nombre', $parametros);
    });
});

test('no sale nada si la plantilla no está aprobada o cambió después', function (Closure $preparar): void {
    aprobarPlantillas();
    $preparar();
    Http::fake();

    expect(envioPorMeta()->error)->toBe('Meta todavía no aprueba el texto actual de esta plantilla.');
    Http::assertNothingSent();
})->with([
    'en revisión'    => fn () => WhatsappPlantilla::query()->update(['meta_estado' => EstadoPlantillaMeta::Pendiente]),
    'texto cambiado' => fn () => WhatsappPlantilla::query()->update(['cuerpo' => 'Otro texto {{cliente.nombre}}.']),
    'nunca se mandó' => fn () => WhatsappPlantilla::query()->update(['meta_estado' => null, 'meta_cuerpo' => null]),
]);

test('solo les manda a los teléfonos permitidos', function (): void {
    aprobarPlantillas();
    Http::fake();

    expect(envioPorMeta('99999999')->error)->toBe('No se envió: este número no está en WHATSAPP_SOLO_A.');

    config(['paqueteria.whatsapp.solo_a' => '']);
    app()->forgetInstance(CanalWhatsApp::class);

    expect(envioPorMeta()->error)->toBe('Fuera de producción solo se envía a los números de WHATSAPP_SOLO_A.');
    Http::assertNothingSent();
});

test('sale del número de la vendedora solo si Meta ya lo autorizó', function (): void {
    aprobarPlantillas();
    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['messages' => [['id' => 'wamid.1']]])
        ->push(['messages' => [['id' => 'wamid.2']]])]);
    config(['paqueteria.whatsapp.solo_a' => '94872194, 94872195']);
    $ana = crearVendedora('Ana');
    $numero = WhatsappNumero::query()->create(['user_id' => $ana->id, 'telefono' => '33012826', 'conectado_at' => now()]);

    expect(envioPorMeta(vendedora: $ana)->desde)->toBeNull();

    $numero->update(['meta_id' => '333']);
    expect(envioPorMeta('94872195', $ana)->desde)->toBe('33012826');

    expect(Http::recorded()->map(fn (array $par): string => $par[0]->url())->all())->toBe([
        'https://graph.facebook.com/v25.0/111/messages',
        'https://graph.facebook.com/v25.0/333/messages',
    ]);
});

test('un error definitivo se explica en español', function (): void {
    aprobarPlantillas();
    Http::fake(errorDeMeta(131031));

    $envio = envioPorMeta();

    expect($envio->estado)->toBe(EstadoEnvio::Fallido)
        ->and($envio->error)->toBe('Meta tiene restringida la cuenta de WhatsApp: revisa la verificación del negocio. (131031)');
});

test('un error pasajero se deja para reintentar', function (int $codigo, int $http): void {
    aprobarPlantillas();
    Http::fake(errorDeMeta($codigo, $http));

    // En las pruebas la cola es inmediata: se agota en el primer intento
    expect(envioPorMeta()->error)->toBe('No se pudo conectar con WhatsApp después de varios intentos.');
})->with([[130429, 429], [999, 503]]);

test('solo reintenta si el mensaje no alcanzó a salir', function (NetworkException $falla, string $esperado): void {
    aprobarPlantillas();
    Http::fake(fn () => throw new ConnectionException($falla->getMessage(), 0, $falla));

    expect(envioPorMeta()->error)->toContain($esperado);
})->with(function (): array {
    $peticion = new Psr7Request('POST', '/');
    $reintenta = 'después de varios intentos';
    $pregunta = 'Confirma con el cliente antes de reintentar';

    return [
        'no se conectó'            => [new ConnectException('Could not resolve host', $peticion), $reintenta],
        'no se conectó a tiempo'   => [new ConnectTimeoutException('Connection timed out', $peticion), $reintenta],
        'ninguna dirección abrió'  => [new NetworkTimeoutException('Failed to connect to api.kapso.ai: Timeout was reached', $peticion), $reintenta],
        'se conectó y no contestó' => [new NetworkTimeoutException('Operation timed out', $peticion), $pregunta],
        'se cortó a medias'        => [new NetworkException('Empty reply from server', $peticion), $pregunta],
    ];
});

test('al reintentar se manda y se guarda el texto vigente', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $envio = envioPorMeta();
    expect($envio->estado)->toBe(EstadoEnvio::Fallido);

    WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_LISTO)->update(['cuerpo' => 'Su paquete {{paquete.codigo}} llegó.']);
    aprobarPlantillas();
    app(AvisosWhatsApp::class)->reintentar($envio);

    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Enviado)
        ->and($envio->mensaje)->toBe("Su paquete {$envio->paquete?->codigo} llegó.")
        ->and(array_keys($envio->parametros ?? []))->toBe(['paquete.codigo']);
});

test('los avisos de Meta actualizan el envío aunque lleguen en desorden', function (): void {
    aprobarPlantillas();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $envio = envioPorMeta();

    estadoDeMensaje('delivered');
    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Entregado);

    estadoDeMensaje('read');
    estadoDeMensaje('delivered');
    estadoDeMensaje('sent');
    estadoDeMensaje('failed');

    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Leido)
        ->and($envio->entregado_at)->not->toBeNull()
        ->and($envio->leido_at)->not->toBeNull();
});

test('un mensaje aceptado que después no se entrega queda como fallido', function (): void {
    aprobarPlantillas();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $envio = envioPorMeta();

    estadoDeMensaje('failed', ['errors' => [['code' => 131026, 'title' => 'Message undeliverable']]]);

    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Fallido)
        ->and($envio->error)->toContain('el número no tiene WhatsApp');
});

test('rechaza avisos sin la firma de Meta', function (): void {
    avisoDeMeta('messages', ['statuses' => []], 'sha256=falsa')->assertForbidden();

    config(['paqueteria.whatsapp.meta.app_secret' => '']);
    avisoDeMeta('messages', ['statuses' => []], 'sha256='.hash_hmac('sha256', '', ''))->assertForbidden();
});

test('Meta verifica la dirección con la clave acordada', function (): void {
    $ruta = '/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=12345&hub.verify_token=';

    // Sin clave configurada no se acepta a nadie
    config(['paqueteria.whatsapp.meta.verificacion' => '']);
    $this->get($ruta)->assertForbidden();

    config(['paqueteria.whatsapp.meta.verificacion' => 'clave']);
    $this->get($ruta.'otra')->assertForbidden();
    $this->get($ruta.'clave')->assertOk()->assertContent('12345');
});

test('manda a revisión las plantillas que Meta no tiene', function (): void {
    Http::fake(fn (Request $request) => $request->method() === 'GET'
        ? Http::response(['data' => []])
        : Http::response(['id' => 'm-'.$request['name'], 'status' => 'PENDING']));

    $this->artisan('whatsapp:plantillas')->assertSuccessful();

    $lista = WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_LISTO)->sole();
    expect($lista->meta_id)->toBe('m-paquete_listo')
        ->and($lista->meta_estado)->toBe(EstadoPlantillaMeta::Pendiente)
        ->and($lista->estaAprobadaPorMeta())->toBeFalse();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request['name'] === 'paquete_listo'
        && $request['parameter_format'] === 'NAMED'
        && str_starts_with($request['components'][0]['text'], 'Hola {{cliente_nombre}}, su paquete {{paquete_codigo}}')
        && str_ends_with($request['components'][0]['text'], 'Tienda')
        && $request['components'][0]['example']['body_text_named_params'][0] === ['param_name' => 'cliente_nombre', 'example' => 'María López']);

    avisoDeMeta('message_template_status_update', ['message_template_id' => 'm-paquete_listo', 'event' => 'APPROVED', 'reason' => 'NONE'])->assertOk();
    expect($lista->refresh()->estaAprobadaPorMeta())->toBeTrue();
});

test('una plantilla cambiada se vuelve a mandar y las iguales no', function (): void {
    aprobarPlantillas();
    $enMeta = WhatsappPlantilla::query()->orderBy('id')->get()->map(fn (WhatsappPlantilla $plantilla): array => [
        'id'              => $plantilla->meta_id,
        'name'            => $plantilla->clave,
        'language'        => 'es',
        'status'          => 'APPROVED',
        'rejected_reason' => 'NONE',
        'components'      => [['type' => 'BODY', 'text' => $plantilla->meta_cuerpo]],
    ])->all();
    $cambiada = WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_PAGADO)->sole();
    $cambiada->update(['cuerpo' => 'Pago recibido, {{cliente.nombre}}. Gracias.']);

    Http::fake(fn (Request $request) => $request->method() === 'GET'
        ? Http::response(['data' => $enMeta])
        : Http::response(['success' => true]));
    $this->actingAs(crearAdministrador());

    Livewire::test(ManageWhatsappPlantillas::class)
        ->assertSee('Cambió: falta enviarla')
        ->callAction('sincronizar')
        ->assertNotified('Plantillas al día con Meta');

    expect($cambiada->refresh()->meta_estado)->toBe(EstadoPlantillaMeta::Pendiente);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === "https://graph.facebook.com/v25.0/{$cambiada->meta_id}");
});

test('no deja guardar un mensaje que Meta rechazaría', function (): void {
    $this->actingAs(crearAdministrador());
    $plantilla = WhatsappPlantilla::query()->firstOrFail();

    Livewire::test(ManageWhatsappPlantillas::class)
        ->callTableAction('edit', $plantilla, ['cuerpo' => 'Hola {{cliente.nombre}}'])
        ->assertHasTableActionErrors(['cuerpo']);
});

test('con el canal real no se puede "conectar" un número escribiéndolo', function (): void {
    $ana = crearVendedora('Ana');
    $this->actingAs($ana);

    Livewire::test(NumerosDeWhatsApp::class)->assertTableActionHidden('conectarWhatsApp', $ana);
});
