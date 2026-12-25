<?php

declare(strict_types=1);

use App\Enums\EstadoPaquete;

test('se puede pasar de cualquier estado a cualquier otro', function (EstadoPaquete $desde, EstadoPaquete $hacia): void {
    expect($desde->puedeCambiarA($hacia))->toBeTrue();
})->with([
    'pendiente → pagado'      => [EstadoPaquete::Pendiente, EstadoPaquete::Pagado],
    'pendiente → despachado'  => [EstadoPaquete::Pendiente, EstadoPaquete::Despachado],
    'pendiente → abandonado'  => [EstadoPaquete::Pendiente, EstadoPaquete::Abandonado],
    'pagado → pendiente'      => [EstadoPaquete::Pagado, EstadoPaquete::Pendiente],
    'pagado → despachado'     => [EstadoPaquete::Pagado, EstadoPaquete::Despachado],
    'pagado → abandonado'     => [EstadoPaquete::Pagado, EstadoPaquete::Abandonado],
    'despachado → pendiente'  => [EstadoPaquete::Despachado, EstadoPaquete::Pendiente],
    'despachado → pagado'     => [EstadoPaquete::Despachado, EstadoPaquete::Pagado],
    'abandonado → pendiente'  => [EstadoPaquete::Abandonado, EstadoPaquete::Pendiente],
    'abandonado → pagado'     => [EstadoPaquete::Abandonado, EstadoPaquete::Pagado],
    'abandonado → despachado' => [EstadoPaquete::Abandonado, EstadoPaquete::Despachado],
]);

test('un despachado solo lo puede abandonar el superadministrador', function (): void {
    expect(EstadoPaquete::Despachado->puedeCambiarA(EstadoPaquete::Abandonado))->toBeFalse()
        ->and(EstadoPaquete::Despachado->motivoNoPermitido(EstadoPaquete::Abandonado))->toBe('No permitido para tu rol')
        ->and(EstadoPaquete::Despachado->puedeCambiarA(EstadoPaquete::Abandonado, esSuperAdmin: true))->toBeTrue();
});

test('no se cambia al mismo estado', function (): void {
    expect(EstadoPaquete::Pagado->puedeCambiarA(EstadoPaquete::Pagado))->toBeFalse()
        ->and(EstadoPaquete::Pagado->otrosEstados())->toBe([
            EstadoPaquete::Pendiente,
            EstadoPaquete::Despachado,
            EstadoPaquete::Abandonado,
        ]);
});

test('cobrado es pagado o despachado', function (): void {
    expect(EstadoPaquete::Pagado->cuentaComoCobrado())->toBeTrue()
        ->and(EstadoPaquete::Despachado->cuentaComoCobrado())->toBeTrue()
        ->and(EstadoPaquete::Pendiente->cuentaComoCobrado())->toBeFalse()
        ->and(EstadoPaquete::Abandonado->cuentaComoCobrado())->toBeFalse();
});

test('las opciones del select usan las etiquetas en español', function (): void {
    expect(EstadoPaquete::opciones())->toBe([
        'pendiente'  => 'Pendiente',
        'pagado'     => 'Pagado',
        'despachado' => 'Despachado',
        'abandonado' => 'Abandonado',
    ]);
});
