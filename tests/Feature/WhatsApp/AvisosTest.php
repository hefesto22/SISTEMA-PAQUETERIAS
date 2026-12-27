<?php

declare(strict_types=1);

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Jobs\EnviarMensajeWhatsApp;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappPlantilla;
use App\Models\WhatsappReglaEstado;
use App\Services\AvisosWhatsApp;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\MensajeSaliente;
use App\WhatsApp\VariablesDePlantilla;
use Database\Seeders\WhatsappSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(WhatsappSeeder::class);
});

function clienteConTelefono(): Cliente
{
    return Cliente::factory()->conTelefono()->create(['nombre' => 'María López']);
}

/**
 * Un canal "real" (no simulado) que hace lo que se le diga.
 */
function usarCanal(Closure $enviar): void
{
    app()->instance(CanalWhatsApp::class, new class($enviar) implements CanalWhatsApp
    {
        public function __construct(private readonly Closure $enviar) {}

        public function enviar(MensajeSaliente $mensaje): string
        {
            return ($this->enviar)($mensaje);
        }

        public function esSimulado(): bool
        {
            return false;
        }
    });
}

test('al crear un paquete se avisa una sola vez que está listo', function (): void {
    $paquete = Paquete::factory()->for(clienteConTelefono())->create(['precio' => 1250]);

    $envio = $paquete->envios()->sole();

    expect($envio->plantilla_clave)->toBe(WhatsappPlantilla::PAQUETE_LISTO)
        ->and($envio->motivo)->toBe(MotivoEnvio::Estado)
        ->and($envio->estado)->toBe(EstadoEnvio::Enviado)
        ->and($envio->simulado)->toBeTrue()
        ->and($envio->mensaje)->toContain('María López', (string) $paquete->codigo, 'L 1,250.00')
        ->and($envio->mensaje)->not->toContain('{{');
});

test('al pagar se avisa el pago y volver a pendiente no avisa nada', function (): void {
    $paquete = Paquete::factory()->for(clienteConTelefono())->create();

    $paquete->cambiarEstado(EstadoPaquete::Pagado);
    $paquete->cambiarEstado(EstadoPaquete::Pendiente);

    expect($paquete->envios()->reorder('id')->pluck('plantilla_clave')->all())
        ->toBe([WhatsappPlantilla::PAQUETE_LISTO, WhatsappPlantilla::PAQUETE_PAGADO]);
});

test('no se avisa con la regla o la plantilla apagadas', function (): void {
    WhatsappReglaEstado::query()->where('estado', EstadoPaquete::Pendiente)->update(['activa' => false]);
    WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_PAGADO)->update(['activa' => false]);

    $paquete = Paquete::factory()->for(clienteConTelefono())->create();
    $paquete->cambiarEstado(EstadoPaquete::Pagado);

    expect(WhatsappEnvio::query()->count())->toBe(0);
});

test('en silencio no se avisa y después vuelve a la normalidad', function (): void {
    $cliente = clienteConTelefono();

    AvisosWhatsApp::enSilencio(fn () => Paquete::factory()->for($cliente)->create());
    expect(WhatsappEnvio::query()->count())->toBe(0);

    Paquete::factory()->for($cliente)->create();
    expect(WhatsappEnvio::query()->count())->toBe(1);
});

test('si la operación se revierte no se avisa', function (): void {
    $cliente = clienteConTelefono();

    try {
        DB::transaction(function () use ($cliente): void {
            Paquete::factory()->for($cliente)->create();

            throw new RuntimeException('algo falló');
        });
    } catch (RuntimeException) {
        // esperado
    }

    expect(WhatsappEnvio::query()->count())->toBe(0);
});

test('un cliente sin teléfono queda como fallido y se puede reintentar', function (): void {
    $cliente = Cliente::factory()->create();
    $paquete = Paquete::factory()->for($cliente)->create();
    $envio = $paquete->envios()->sole();

    expect($envio->estado)->toBe(EstadoEnvio::Fallido)
        ->and($envio->error)->toBe('El cliente no tiene un teléfono válido.');

    $cliente->telefonos()->create(['numero' => '9487-2194', 'es_principal' => true]);
    app(AvisosWhatsApp::class)->reintentar($envio);

    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Enviado)
        ->and($envio->telefono)->toBe('94872194')
        ->and($envio->error)->toBeNull();
});

test('el canal recibe el número con código de país', function (): void {
    $recibidos = new ArrayObject;
    usarCanal(function (MensajeSaliente $mensaje) use ($recibidos): string {
        $recibidos->append($mensaje->telefono);

        return 'wamid.1';
    });

    $cliente = Cliente::factory()->create();
    $cliente->telefonos()->create(['numero' => '9487-2194', 'es_principal' => true]);
    $envio = Paquete::factory()->for($cliente)->create()->envios()->sole();

    expect($recibidos->getArrayCopy())->toBe(['50494872194'])
        ->and($envio->externo_id)->toBe('wamid.1')
        ->and($envio->simulado)->toBeFalse();
});

test('con el canal real el mensaje va a la cola', function (): void {
    Queue::fake([EnviarMensajeWhatsApp::class]);
    usarCanal(fn (): string => 'wamid.1');

    $envio = Paquete::factory()->for(clienteConTelefono())->create()->envios()->sole();

    expect($envio->estado)->toBe(EstadoEnvio::EnCola);
    Queue::assertPushed(EnviarMensajeWhatsApp::class, 1);
});

test('un rechazo de WhatsApp queda como fallido con su motivo', function (): void {
    usarCanal(fn (): string => throw new MensajeRechazadoException('El número no tiene WhatsApp.'));

    $envio = Paquete::factory()->for(clienteConTelefono())->create()->envios()->sole();

    expect($envio->estado)->toBe(EstadoEnvio::Fallido)
        ->and($envio->error)->toBe('El número no tiene WhatsApp.');
});

test('si WhatsApp se cae, el paquete se crea y el pago se registra igual', function (): void {
    usarCanal(fn (): string => throw new RuntimeException('sin conexión'));

    $paquete = Paquete::factory()->for(clienteConTelefono())->create();
    $paquete->cambiarEstado(EstadoPaquete::Pagado);

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Pagado)
        ->and($paquete->envios()->fallidos()->count())->toBe(2);
});

test('el vencimiento se describe en palabras', function (int $dias, string $texto): void {
    $paquete = Paquete::factory()->create();
    $paquete->forceFill(['vence_at' => today()->addDays($dias)])->saveQuietly();

    expect(VariablesDePlantilla::estadoVencimiento($paquete->refresh()))->toBe($texto);
})->with([
    [3, 'vence en 3 días'],
    [1, 'vence mañana'],
    [0, 'vence hoy'],
    [-1, 'venció ayer'],
    [-5, 'venció hace 5 días'],
]);

test('detecta variables que no existen', function (): void {
    expect(VariablesDePlantilla::desconocidas('Hola {{ cliente.nombre }}, {{paquete.total}} {{paquete.total}}'))->toBe(['paquete.total']);
});
