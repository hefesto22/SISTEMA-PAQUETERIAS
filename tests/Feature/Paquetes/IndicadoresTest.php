<?php

declare(strict_types=1);

use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Services\IndicadoresPaqueteria;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00'));
});

/**
 * Hoy: 15 de diciembre de 2026.
 *  Ana:  pendiente 100 (12 dic) · pagado 200 (10 dic) · despachado 300 (5 dic)
 *        abandonado 50 (3 dic, se abandonó en diciembre)
 *        pendiente 400 creado el 25 nov: venció el 2 dic (hace 13 días)
 *  Beto: pendiente 1000 (14 dic)
 *
 * @return array{ana: User, beto: User, admin: User}
 */
function ventasDeDiciembre(): array
{
    $ana = crearVendedora('Ana');
    $beto = crearVendedora('Beto');

    $deAna = Cliente::factory()->deVendedor($ana)->create();
    $deBeto = Cliente::factory()->deVendedor($beto)->create();

    Paquete::factory()->for($deAna)->creadoHace(3)->create(['precio' => 100]);
    Paquete::factory()->for($deAna)->creadoHace(5)->pagado()->create(['precio' => 200]);
    Paquete::factory()->for($deAna)->creadoHace(10)->despachado()->create(['precio' => 300]);
    Paquete::factory()->for($deAna)->creadoHace(12)->abandonado()->create(['precio' => 50]);
    Paquete::factory()->for($deAna)->creadoHace(20)->create(['precio' => 400]);
    Paquete::factory()->for($deBeto)->creadoHace(1)->create(['precio' => 1000]);

    return [
        'ana'   => $ana,
        'beto'  => $beto,
        'admin' => crearAdministrador(),
    ];
}

test('inicio cuenta cada número por su propia fecha', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $inicio = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes'])->inicio();

    expect($inicio['total'])->toBe(['cantidad' => 4, 'monto' => 1600.0])
        ->and($inicio['pendiente'])->toBe(['cantidad' => 2, 'monto' => 1100.0])
        ->and($inicio['cobrado'])->toBe(['cantidad' => 2, 'monto' => 500.0])
        ->and($inicio['despachado'])->toBe(['cantidad' => 1, 'monto' => 300.0])
        ->and($inicio['abandonado'])->toBe(['cantidad' => 1, 'monto' => 50.0])
        ->and($inicio['vencidos'])->toBe(['cantidad' => 1, 'monto' => 400.0]);
});

test('los vencidos de inicio son los que vencieron dentro del periodo', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $hoy = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'hoy'])->inicio();
    $mesPasado = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes_pasado'])->inicio();

    expect($hoy['vencidos']['cantidad'])->toBe(0)
        ->and($hoy['total']['cantidad'])->toBe(0)
        ->and($mesPasado['vencidos']['cantidad'])->toBe(0)
        ->and($mesPasado['total'])->toBe(['cantidad' => 1, 'monto' => 400.0]);
});

test('una vendedora solo suma lo suyo aunque pida otro vendedor', function (): void {
    ['ana' => $ana, 'beto' => $beto] = ventasDeDiciembre();

    $inicio = IndicadoresPaqueteria::desdeFiltros($ana, ['periodo' => 'mes', 'vendedor_id' => $beto->id])->inicio();

    expect($inicio['total'])->toBe(['cantidad' => 3, 'monto' => 600.0])
        ->and($inicio['pendiente'])->toBe(['cantidad' => 1, 'monto' => 100.0]);
});

test('administración puede filtrar por vendedor', function (): void {
    ['admin' => $admin, 'beto' => $beto] = ventasDeDiciembre();

    $inicio = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes', 'vendedor_id' => (string) $beto->id])->inicio();

    expect($inicio['total'])->toBe(['cantidad' => 1, 'monto' => 1000.0]);
});

test('el periodo personalizado y el de todo', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $personalizado = IndicadoresPaqueteria::desdeFiltros($admin, [
        'periodo' => 'personalizado',
        'desde'   => '2026-12-12',
        'hasta'   => '2026-12-14',
    ])->inicio();
    $todo = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'todo'])->inicio();

    expect($personalizado['total']['monto'])->toBe(1100.0)
        ->and($todo['total']['monto'])->toBe(2000.0);
});

test('métricas: vendido incluye abandonados y por cobrar es a hoy', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $m = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes'])->metricas();

    expect($m['vendido'])->toBe(['cantidad' => 5, 'monto' => 1650.0])
        ->and($m['cobrado'])->toBe(['cantidad' => 2, 'monto' => 500.0])
        ->and($m['por_cobrar'])->toBe(['cantidad' => 3, 'monto' => 1500.0])
        ->and($m['vencido'])->toBe(['cantidad' => 1, 'monto' => 400.0])
        ->and($m['abandonados'])->toBe(['cantidad' => 1, 'monto' => 50.0])
        ->and($m['ticket_promedio'])->toBe(330.0)
        ->and(round($m['tasa_cobro'], 4))->toBe(0.3030)
        ->and($m['dias_para_pagar'])->not->toBeNull();
});

test('paquetes por estado del periodo, de más a menos', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $porEstado = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes'])->paquetesPorEstado();

    expect(array_keys($porEstado))->toBe(['pendiente', 'pagado', 'despachado', 'abandonado'])
        ->and($porEstado['pendiente'])->toBe(['cantidad' => 2, 'monto' => 1100.0])
        ->and($porEstado['abandonado'])->toBe(['cantidad' => 1, 'monto' => 50.0]);
});

test('top vendedores ordena por lo vendido y compara contra el primero', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $top = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes'])->topVendedores();

    expect(array_column($top, 'nombre'))->toBe(['Beto', 'Ana'])
        ->and($top[1]['paquetes'])->toBe(4)
        ->and($top[1]['vendido'])->toBe(650.0)
        ->and($top[1]['cobrado'])->toBe(500.0)
        ->and($top[1]['abandonados'])->toBe(1)
        ->and($top[1]['proporcion'])->toBe(0.65)
        ->and($top[0]['proporcion'])->toBe(1.0);
});

test('la deuda de pagos respeta el periodo y la de métricas es a hoy', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $todo = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'todo'])->deudaDelPeriodo();
    $mes = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes'])->deudaDelPeriodo();

    expect($todo)->toBe([
        'cantidad'         => 3,
        'monto'            => 1500.0,
        'clientes'         => 2,
        'vencido_cantidad' => 1,
        'vencido_monto'    => 400.0,
    ])
        ->and($mes['monto'])->toBe(1100.0)
        ->and($mes['vencido_cantidad'])->toBe(0);
});

test('la deuda por antigüedad reparte lo pendiente por días de atraso', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $tramos = IndicadoresPaqueteria::desdeFiltros($admin, [])->deudaPorAntiguedad();

    expect($tramos)->toBe([
        'al_dia' => 1100.0,
        'd1_7'   => 0.0,
        'd8_15'  => 400.0,
        'd16_30' => 0.0,
        'd31_60' => 0.0,
        'd60'    => 0.0,
    ]);
});

test('la evolución va por día y cuadra con lo vendido y cobrado del mes', function (): void {
    ['admin' => $admin] = ventasDeDiciembre();

    $indicadores = IndicadoresPaqueteria::desdeFiltros($admin, ['periodo' => 'mes']);
    $serie = $indicadores->evolucion();

    expect($serie['unidad'])->toBe('day')
        ->and($serie['etiquetas'])->toHaveCount(15)
        ->and($serie['etiquetas'][0])->toBe('1 dic')
        ->and(array_sum($serie['vendido']))->toBe(1650.0)
        ->and(array_sum($serie['cobrado']))->toBe(500.0)
        ->and($indicadores->evolucion('week')['unidad'])->toBe('week');
});
