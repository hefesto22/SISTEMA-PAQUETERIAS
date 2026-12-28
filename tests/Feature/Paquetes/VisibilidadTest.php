<?php

declare(strict_types=1);

use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Widgets\PaquetesVencidosWidget;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/**
 * Dos vendedoras, cada una con un cliente y un paquete.
 *
 * @return array{ana: User, beto: User, clienteDeAna: Cliente, clienteDeBeto: Cliente, paqueteDeAna: Paquete, paqueteDeBeto: Paquete}
 */
function dosVendedorasConSusPaquetes(): array
{
    $ana = crearVendedora('Ana');
    $beto = crearVendedora('Beto');

    $clienteDeAna = Cliente::factory()->deVendedor($ana)->create();
    $clienteDeBeto = Cliente::factory()->deVendedor($beto)->create();

    return [
        'ana'           => $ana,
        'beto'          => $beto,
        'clienteDeAna'  => $clienteDeAna,
        'clienteDeBeto' => $clienteDeBeto,
        'paqueteDeAna'  => Paquete::factory()->for($clienteDeAna)->create(),
        'paqueteDeBeto' => Paquete::factory()->for($clienteDeBeto)->create(),
    ];
}

test('una vendedora solo ve sus clientes y sus paquetes', function (): void {
    $e = dosVendedorasConSusPaquetes();

    expect(Cliente::query()->visiblePara($e['ana'])->pluck('id')->all())->toBe([$e['clienteDeAna']->id])
        ->and(Paquete::query()->visiblePara($e['ana'])->pluck('id')->all())->toBe([$e['paqueteDeAna']->id]);
});

test('administración ve todo', function (): void {
    dosVendedorasConSusPaquetes();
    $admin = crearAdministrador();

    expect(Paquete::query()->visiblePara($admin)->count())->toBe(2)
        ->and(Cliente::query()->visiblePara($admin)->count())->toBe(2)
        ->and($admin->veSoloLoSuyo())->toBeFalse();
});

test('las policies no dejan ver ni editar lo de otra vendedora', function (): void {
    $e = dosVendedorasConSusPaquetes();
    $ana = $e['ana'];

    expect($ana->can('view', $e['paqueteDeAna']))->toBeTrue()
        ->and($ana->can('update', $e['paqueteDeAna']))->toBeTrue()
        ->and($ana->can('view', $e['paqueteDeBeto']))->toBeFalse()
        ->and($ana->can('update', $e['paqueteDeBeto']))->toBeFalse()
        ->and($ana->can('view', $e['clienteDeBeto']))->toBeFalse()
        ->and($ana->can('delete', $e['paqueteDeAna']))->toBeFalse();
});

test('la lista de paquetes de una vendedora no muestra los de otra', function (): void {
    $e = dosVendedorasConSusPaquetes();
    $this->actingAs($e['ana']);

    Livewire::test(ListPaquetes::class)
        ->assertCanSeeTableRecords([$e['paqueteDeAna']])
        ->assertCanNotSeeTableRecords([$e['paqueteDeBeto']]);
});

test('la lista de clientes de una vendedora no muestra los de otra', function (): void {
    $e = dosVendedorasConSusPaquetes();
    $this->actingAs($e['ana']);

    Livewire::test(ListClientes::class)
        ->assertCanSeeTableRecords([$e['clienteDeAna']])
        ->assertCanNotSeeTableRecords([$e['clienteDeBeto']]);
});

test('administración ve los paquetes de todas en la lista', function (): void {
    $e = dosVendedorasConSusPaquetes();
    $this->actingAs(crearAdministrador());

    Livewire::test(ListPaquetes::class)
        ->assertCanSeeTableRecords([$e['paqueteDeAna'], $e['paqueteDeBeto']]);
});

test('"Vencidos" muestra todos los que cuenta, aunque sean viejos', function (): void {
    $ana = crearVendedora('Ana');
    $cliente = Cliente::factory()->deVendedor($ana)->create();
    $reciente = Paquete::factory()->for($cliente)->vencido(2)->create();
    $viejo = Paquete::factory()->for($cliente)->vencido(120)->create();

    $this->actingAs($ana);

    expect(PaqueteResource::cantidadVencidos())->toBe(2);

    $this->get(PaqueteResource::urlDePestana('vencidos'))
        ->assertOk()
        ->assertSee('2 paquetes vencidos')
        ->assertSee([$reciente->codigo, $viejo->codigo]);
});

test('la lista abre con el mismo periodo y vendedor que contó la tarjeta', function (): void {
    ['ana' => $ana, 'clienteDeAna' => $deAna, 'clienteDeBeto' => $deBeto] = dosVendedorasConSusPaquetes();
    $viejo = Paquete::factory()->for($deAna)->vencido(120)->create();
    $reciente = Paquete::factory()->for($deAna)->vencido(1)->create();
    $deOtra = Paquete::factory()->for($deBeto)->vencido(1)->create();

    $url = PaqueteResource::urlDePestana('vencidos', CarbonImmutable::today()->subDays(30), CarbonImmutable::today()->endOfDay(), $ana->id);

    $this->actingAs(crearAdministrador())->get($url)
        ->assertOk()
        ->assertSee('1 paquete vencido')
        ->assertSee($reciente->codigo)
        ->assertDontSee([$viejo->codigo, $deOtra->codigo]);
});

test('la franja de vencidos de Inicio abre los mismos que cuenta', function (): void {
    $this->travelTo('2026-12-28 10:00:00');

    $ana = crearVendedora('Ana');
    $cliente = Cliente::factory()->deVendedor($ana)->create();
    // Creado en noviembre y vencido en diciembre: cuenta para este mes
    $deEsteMes = Paquete::factory()->for($cliente)->vencido(24)->create();
    $delMesPasado = Paquete::factory()->for($cliente)->vencido(40)->create();

    $this->actingAs($ana);

    Livewire::test(PaquetesVencidosWidget::class, ['pageFilters' => ['periodo' => 'mes']])->assertSeeInOrder(['1', 'Paquetes vencidos']);

    $this->get(PaqueteResource::urlDePestana('vencidos', CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today()->endOfMonth(), porVencimiento: true))
        ->assertOk()
        ->assertSee('1 paquete vencido')
        ->assertSee($deEsteMes->codigo)
        ->assertDontSee($delMesPasado->codigo);
});

test('los contadores de las pestañas siguen al filtro recién elegido', function (): void {
    $cliente = Cliente::factory()->create();
    Paquete::factory()->for($cliente)->vencido(120)->create();
    Paquete::factory()->for($cliente)->create();

    $this->actingAs(crearAdministrador());

    Livewire::test(ListPaquetes::class)
        ->assertSee('1 paquete')
        ->set('tableFilters.periodo.periodo', 'todo')
        ->assertSee('2 paquetes')
        ->assertSeeInOrder(['Todos', '2', 'Pendiente', '2', 'Vencidos', '1'])
        ->set('tableFilters.periodo.periodo', 'semana')
        ->assertSee('1 paquete')
        ->assertDontSee('2 paquetes');
});
