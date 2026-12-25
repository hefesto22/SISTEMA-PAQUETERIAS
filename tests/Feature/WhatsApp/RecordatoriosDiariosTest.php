<?php

declare(strict_types=1);

use App\Enums\EstadoEjecucion;
use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappEjecucion;
use App\Models\WhatsappEnvio;
use App\Services\AvisosWhatsApp;
use App\Services\IndicadoresPaqueteria;
use Database\Seeders\WhatsappSeeder;

beforeEach(function (): void {
    $this->seed(WhatsappSeeder::class);
    $this->travelTo(now()->setTime(9, 0));
});

/**
 * Pendiente que vence dentro de N días (negativo: ya venció), sin avisos previos.
 */
function paqueteQueVenceEn(int $dias, ?Cliente $cliente = null): Paquete
{
    return AvisosWhatsApp::enSilencio(function () use ($dias, $cliente): Paquete {
        $paquete = Paquete::factory()->for($cliente ?? Cliente::factory()->conTelefono())->create();
        $paquete->forceFill(['vence_at' => today()->addDays($dias)])->saveQuietly();

        return $paquete;
    });
}

/**
 * @return list<int>
 */
function paquetesRecordados(): array
{
    $envios = WhatsappEnvio::query()
        ->where('motivo', MotivoEnvio::Vencimiento)
        ->orderBy('paquete_id')
        ->get();

    return array_values(array_map(fn (WhatsappEnvio $envio): int => (int) $envio->paquete_id, $envios->all()));
}

test('solo recuerda los pendientes de los días elegidos', function (): void {
    $dentro = array_map(fn (int $dias): int => (int) paqueteQueVenceEn($dias)->getKey(), [-2, -1, 0, 1, 2]);
    paqueteQueVenceEn(-3);
    paqueteQueVenceEn(3);
    AvisosWhatsApp::enSilencio(fn () => paqueteQueVenceEn(0)->cambiarEstado(EstadoPaquete::Pagado));
    paqueteQueVenceEn(0)->delete();

    $this->artisan('whatsapp:recordatorios')->assertSuccessful();

    expect(paquetesRecordados())->toBe($dentro)
        ->and(WhatsappEjecucion::query()->sole()->estado)->toBe(EstadoEjecucion::Completada);
});

test('respeta los días que eligió administración', function (): void {
    WhatsappAjuste::actual()->update(['vencimiento_dias' => [-1]]);
    paqueteQueVenceEn(0);
    // "1 día antes" es el que vence mañana
    $manana = paqueteQueVenceEn(1);
    paqueteQueVenceEn(-1);

    $this->artisan('whatsapp:recordatorios');

    expect(paquetesRecordados())->toBe([(int) $manana->getKey()]);
});

test('corre una sola vez al día aunque se dispare cada minuto', function (): void {
    paqueteQueVenceEn(0);

    $this->artisan('whatsapp:recordatorios');
    $this->travel(1)->minutes();
    $this->artisan('whatsapp:recordatorios');
    $this->artisan('whatsapp:recordatorios --ahora');

    expect(paquetesRecordados())->toHaveCount(1);

    $this->travel(1)->days();
    $this->artisan('whatsapp:recordatorios');

    expect(paquetesRecordados())->toHaveCount(2)
        ->and(WhatsappEjecucion::query()->count())->toBe(2);
});

test('solo corre a la hora configurada o poco después', function (string $hora, bool $corre): void {
    paqueteQueVenceEn(0);
    $this->travelTo(now()->setTimeFromTimeString($hora));

    $this->artisan('whatsapp:recordatorios');

    expect(WhatsappEjecucion::query()->exists())->toBe($corre);
})->with([
    ['08:59', false],
    ['09:00', true],
    ['11:30', true],
    ['12:01', false],
    ['23:00', false],
]);

test('apagado no manda nada', function (): void {
    WhatsappAjuste::actual()->update(['vencimiento_activo' => false]);
    paqueteQueVenceEn(0);

    $this->artisan('whatsapp:recordatorios --ahora');

    expect(WhatsappEnvio::query()->count())->toBe(0);
});

test('omite el paquete que ya tuvo un recordatorio manual hoy', function (): void {
    $paquete = paqueteQueVenceEn(0);
    $avisos = app(AvisosWhatsApp::class);
    $plantilla = $avisos->plantillaRecordatorio() ?? throw new RuntimeException('falta la plantilla');

    $avisos->recordatorioManual($paquete, $plantilla, User::factory()->create());
    $this->artisan('whatsapp:recordatorios');

    expect(paquetesRecordados())->toBe([])
        ->and(WhatsappEjecucion::query()->sole()->omitidos)->toBe(1);
});

test('una corrida que se cortó se retoma sin repetir mensajes', function (): void {
    paqueteQueVenceEn(0);
    $this->artisan('whatsapp:recordatorios');
    WhatsappEjecucion::query()->sole()->update(['estado' => EstadoEjecucion::Fallida]);
    paqueteQueVenceEn(1);

    $this->artisan('whatsapp:recordatorios');

    expect(paquetesRecordados())->toHaveCount(2)
        ->and(WhatsappEjecucion::query()->sole()->estado)->toBe(EstadoEjecucion::Completada);
});

test('recuperado es el paquete que se paga en los 14 días siguientes', function (): void {
    $administrador = crearAdministrador();
    $aTiempo = paqueteQueVenceEn(0);
    $tarde = paqueteQueVenceEn(0);
    paqueteQueVenceEn(0);

    $this->artisan('whatsapp:recordatorios');
    // Un segundo recordatorio no lo cuenta dos veces
    $this->travel(1)->days();
    $this->artisan('whatsapp:recordatorios');

    AvisosWhatsApp::enSilencio(function () use ($aTiempo, $tarde): void {
        $this->travel(5)->days();
        $aTiempo->cambiarEstado(EstadoPaquete::Pagado);
        $this->travel(20)->days();
        $tarde->cambiarEstado(EstadoPaquete::Pagado);
    });

    expect((new IndicadoresPaqueteria($administrador))->recordatorios())
        ->toBe(['enviados' => 6, 'paquetes' => 3, 'recuperados' => 1]);
});
