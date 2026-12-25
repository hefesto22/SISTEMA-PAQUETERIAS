<?php

declare(strict_types=1);

use App\Domain\Exceptions\DiasGraciaNoEditablesException;
use App\Domain\Exceptions\TransicionEstadoInvalidaException;
use App\Enums\EstadoPaquete;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\PaqueteMovimiento;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:30:00'));
});

test('al crearse recibe su código PKG con seis dígitos', function (): void {
    $paquete = Paquete::factory()->create();

    expect($paquete->codigo)
        ->toBe('PKG-'.str_pad((string) $paquete->id, 6, '0', STR_PAD_LEFT))
        ->toMatch('/^PKG-\d{6}$/');
});

test('vence a los 7 días base más los días de gracia', function (): void {
    $sinGracia = Paquete::factory()->create(['dias_gracia' => 0]);
    $conGracia = Paquete::factory()->create(['dias_gracia' => 3]);

    expect((string) $sinGracia->vence_at)->toBe('2026-12-22 00:00:00')
        ->and((string) $conGracia->vence_at)->toBe('2026-12-25 00:00:00');
});

test('los días base salen de la configuración', function (): void {
    config(['paqueteria.dias_base_vencimiento' => 10]);

    $paquete = Paquete::factory()->create(['dias_gracia' => 0]);

    expect((string) $paquete->vence_at)->toBe('2026-12-25 00:00:00');
});

test('cambiar los días de gracia recalcula el vencimiento desde la fecha de creación', function (): void {
    $paquete = Paquete::factory()->create(['dias_gracia' => 0]);

    $this->travel(5)->days();
    $paquete->update(['dias_gracia' => 4]);

    expect((string) $paquete->refresh()->vence_at)->toBe('2026-12-26 00:00:00');
});

test('si no se indica vendedor toma el del cliente', function (): void {
    $vendedora = crearVendedora();
    $cliente = Cliente::factory()->deVendedor($vendedora)->create();

    $paquete = Paquete::factory()->for($cliente)->create();

    expect($paquete->vendedor_id)->toBe($vendedora->id);
});

test('deja el movimiento inicial en el historial', function (): void {
    $paquete = Paquete::factory()->create();

    $movimiento = $paquete->movimientos()->sole();

    expect($movimiento)->toBeInstanceOf(PaqueteMovimiento::class)
        ->and($movimiento->estado_anterior)->toBeNull()
        ->and($movimiento->estado_nuevo)->toBe(EstadoPaquete::Pendiente);
});

test('pagar y despachar marca las fechas y suma movimientos', function (): void {
    $paquete = Paquete::factory()->create();

    $paquete->cambiarEstado(EstadoPaquete::Pagado, 'Transferencia');

    expect($paquete->estado)->toBe(EstadoPaquete::Pagado)
        ->and($paquete->pagado_at)->not->toBeNull();

    $paquete->cambiarEstado(EstadoPaquete::Despachado);

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Despachado)
        ->and($paquete->despachado_at)->not->toBeNull()
        ->and($paquete->movimientos()->count())->toBe(3)
        ->and($paquete->movimientos()->where('nota', 'Transferencia')->exists())->toBeTrue();
});

test('despachar un pendiente lo deja cobrado', function (): void {
    $paquete = Paquete::factory()->create();

    $paquete->cambiarEstado(EstadoPaquete::Despachado);

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Despachado)
        ->and($paquete->estaCobrado())->toBeTrue()
        ->and($paquete->pagado_at)->not->toBeNull()
        ->and($paquete->despachado_at)->not->toBeNull()
        ->and(Paquete::query()->cobrados()->pluck('id')->all())->toBe([$paquete->id]);
});

test('pasar de pagado a despachado conserva la fecha de cobro', function (): void {
    $paquete = Paquete::factory()->create();
    $paquete->cambiarEstado(EstadoPaquete::Pagado);
    $pagadoAt = (string) $paquete->pagado_at;

    $this->travel(2)->days();
    $paquete->cambiarEstado(EstadoPaquete::Despachado);

    expect((string) $paquete->refresh()->pagado_at)->toBe($pagadoAt);
});

test('un despachado se puede corregir a pendiente o a pagado', function (): void {
    $paraPendiente = Paquete::factory()->despachado()->create();
    $paraPagado = Paquete::factory()->despachado()->create();

    $paraPendiente->cambiarEstado(EstadoPaquete::Pendiente);
    $paraPagado->cambiarEstado(EstadoPaquete::Pagado);

    expect($paraPendiente->refresh()->pagado_at)->toBeNull()
        ->and($paraPendiente->despachado_at)->toBeNull()
        ->and($paraPagado->refresh()->pagado_at)->not->toBeNull()
        ->and($paraPagado->despachado_at)->toBeNull();
});

test('un despachado no se puede abandonar si no es superadministrador', function (): void {
    $this->actingAs(crearAdministrador());
    $paquete = Paquete::factory()->despachado()->create();

    $paquete->cambiarEstado(EstadoPaquete::Abandonado);
})->throws(TransicionEstadoInvalidaException::class);

test('los días de gracia solo se cambian mientras está pendiente', function (): void {
    $paquete = Paquete::factory()->pagado()->create();

    $paquete->refresh()->update(['dias_gracia' => 5]);
})->throws(DiasGraciaNoEditablesException::class);

test('volver a pendiente corrige el pago registrado', function (): void {
    $paquete = Paquete::factory()->pagado()->create();

    $paquete->cambiarEstado(EstadoPaquete::Pendiente, 'Pago rebotado');

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Pendiente)
        ->and($paquete->pagado_at)->toBeNull();
});

test('un pendiente con el plazo cumplido está vencido y sabe hace cuántos días', function (): void {
    $vencido = Paquete::factory()->vencido(4)->create();
    $vigente = Paquete::factory()->creadoHace(2)->create();
    $pagado = Paquete::factory()->vencido(4)->pagado()->create();

    expect($vencido->estaVencido())->toBeTrue()
        ->and($vencido->diasVencido())->toBe(4)
        ->and($vigente->estaVencido())->toBeFalse()
        ->and($pagado->refresh()->estaVencido())->toBeFalse()
        ->and(Paquete::query()->vencidos()->pluck('id')->all())->toBe([$vencido->id]);
});

test('se busca por código, por número o por teléfono del cliente', function (): void {
    $cliente = Cliente::factory()->conTelefono('94872194')->create(['nombre' => 'María Hernández']);
    $paquete = Paquete::factory()->for($cliente)->create();
    $otro = Paquete::factory()
        ->for(Cliente::factory()->conTelefono('33445566')->create(['nombre' => 'José López']))
        ->create();

    $porCodigo = Paquete::query()->buscar((string) $paquete->codigo)->pluck('id')->all();
    $porTelefono = Paquete::query()->buscar('+504 9487-2194')->pluck('id')->all();
    $porNombre = Paquete::query()->buscar('maría')->pluck('id')->all();

    expect($porCodigo)->toBe([$paquete->id])
        ->and($porTelefono)->toBe([$paquete->id])
        ->and($porNombre)->toBe([$paquete->id])
        ->and($porCodigo)->not->toContain($otro->id);
});
