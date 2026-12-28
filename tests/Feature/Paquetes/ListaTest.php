<?php

declare(strict_types=1);

use App\Enums\EstadoPaquete;
use App\Filament\Resources\Clientes\Pages\ViewCliente;
use App\Filament\Resources\Clientes\RelationManagers\PaquetesRelationManager;
use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Support\FichaPaquete;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/*
 * La lista de paquetes: el plazo en palabras, el botón del paso que sigue,
 * los filtros a la vista y la pestaña de vencidos con todo su historial.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-28 12:00:00');
});

function clienteDe(User $vendedora, string $nombre = 'Jesús López'): Cliente
{
    return Cliente::factory()->conTelefono()->deVendedor($vendedora)->create(['nombre' => $nombre]);
}

test('el plazo se dice en palabras según cómo va el paquete', function (): void {
    $cliente = clienteDe(crearVendedora('Ana'));
    $plazo = fn (Paquete $paquete): array => (new FichaPaquete($paquete))->plazoEnLaLista();

    $pendiente = Paquete::factory()->for($cliente)->creadoHace(3)->create();
    $venceHoy = Paquete::factory()->for($cliente)->creadoHace(7)->create();
    $vencido = Paquete::factory()->for($cliente)->creadoHace(8)->create();

    expect($plazo($pendiente))->toBe(['texto' => 'Vence en 4 días', 'detalle' => '1 ene 2027', 'color' => null])
        ->and($plazo($venceHoy))->toBe(['texto' => 'Vence hoy', 'detalle' => '28 dic', 'color' => 'warning'])
        ->and($plazo($vencido))->toBe(['texto' => '1 día de atraso', 'detalle' => 'Venció el 27 dic', 'color' => 'danger']);

    $pendiente->cambiarEstado(EstadoPaquete::Pagado);
    expect($plazo($pendiente))->toBe(['texto' => 'Pagó hoy', 'detalle' => '28 dic', 'color' => 'gray']);

    $this->travel(1)->days();
    expect($plazo($pendiente)['texto'])->toBe('Pagó ayer');

    $this->travel(2)->days();
    expect($plazo($pendiente)['texto'])->toBe('Pagó hace 3 días');

    $venceHoy->cambiarEstado(EstadoPaquete::Abandonado);
    expect($plazo($venceHoy))->toBe(['texto' => 'Nadie lo reclamó', 'detalle' => '31 dic', 'color' => 'gray']);
});

test('cada fila ofrece el paso que sigue y al tocarla abre la ficha', function (): void {
    $ana = crearVendedora('Ana');
    $paquete = Paquete::factory()->for(clienteDe($ana))->creadoHace(3)->create();
    $this->actingAs($ana);

    $fila = fn (string $accion): TestAction => TestAction::make($accion)->table($paquete);

    $lista = Livewire::test(ListPaquetes::class)
        ->assertActionHasLabel($fila('avanzar'), 'Registrar pago')
        ->assertActionVisible($fila('recordatorio'))
        ->callAction($fila('avanzar'));

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Pagado)
        ->and($lista->instance()->getTable()->getRecordUrl($paquete))->toBe(PaqueteResource::getUrl('view', ['record' => $paquete]));

    $lista->assertActionHasLabel($fila('avanzar'), 'Despachar')
        ->assertActionHidden($fila('recordatorio'))
        ->callAction($fila('avanzar'))
        ->assertActionHidden($fila('avanzar'));

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Despachado);
});

test('"Vencidos" se abre con todo el historial y al salir vuelve el periodo que había', function (): void {
    $ana = crearVendedora('Ana');
    $cliente = clienteDe($ana);
    $viejo = Paquete::factory()->for($cliente)->vencido(120)->create();
    $reciente = Paquete::factory()->for($cliente)->vencido(2)->create();
    $this->actingAs($ana);

    Livewire::test(ListPaquetes::class)
        ->set('tableFilters.periodo.periodo', 'mes')
        // El contador ya incluye el viejo, aunque no sea de este mes
        ->assertSeeInOrder(['1 paquete de este mes', 'Vencidos', '2', 'Pagado'])
        ->assertCanNotSeeTableRecords([$viejo])
        ->set('activeTab', 'vencidos')
        ->assertSee('2 paquetes vencidos')
        ->assertDontSee('Filtros activos')
        ->assertCanSeeTableRecords([$viejo, $reciente], inOrder: true)
        ->set('activeTab', 'todos')
        ->assertSet('tableFilters.periodo.periodo', 'mes')
        ->assertCanNotSeeTableRecords([$viejo]);
});

test('desde el menú, al salir de "Vencidos" queda el periodo de siempre', function (): void {
    $this->actingAs(crearAdministrador());

    Livewire::withQueryParams(['tab' => 'vencidos', 'filters' => ['periodo' => ['periodo' => 'todo']]])
        ->test(ListPaquetes::class)
        ->assertSet('activeTab', 'vencidos')
        ->set('activeTab', 'pendiente')
        ->assertSet('tableFilters.periodo.periodo', 'ultimos_2_meses');
});

test('unas fechas escogidas a propósito se respetan en "Vencidos"', function (): void {
    $cliente = clienteDe(crearVendedora('Ana'));
    $viejo = Paquete::factory()->for($cliente)->vencido(120)->create();
    $reciente = Paquete::factory()->for($cliente)->vencido(2)->create();
    $this->actingAs(crearAdministrador());

    Livewire::test(ListPaquetes::class)
        ->set('tableFilters.periodo', ['periodo' => 'personalizado', 'desde' => '2026-12-01', 'hasta' => '2026-12-28'])
        ->set('activeTab', 'vencidos')
        ->assertSet('tableFilters.periodo.periodo', 'personalizado')
        ->assertCanSeeTableRecords([$reciente])
        ->assertCanNotSeeTableRecords([$viejo]);
});

test('quitar los filtros devuelve el periodo de siempre', function (): void {
    $ana = crearVendedora('Ana');
    $deAna = Paquete::factory()->for(clienteDe($ana))->create();
    $deBeto = Paquete::factory()->for(clienteDe(crearVendedora('Beto')))->create();
    $this->actingAs(crearAdministrador());

    Livewire::test(ListPaquetes::class)
        ->set('tableFilters.periodo.periodo', 'todo')
        ->set('tableFilters.vendedor_id.value', $ana->id)
        ->assertSee('Todas las fechas')
        ->assertCanSeeTableRecords([$deAna])
        ->assertCanNotSeeTableRecords([$deBeto])
        ->call('removeTableFilters')
        ->assertSet('tableFilters.periodo.periodo', 'ultimos_2_meses')
        ->assertCanSeeTableRecords([$deAna, $deBeto]);
});

test('el vendedor solo se muestra y se filtra desde administración', function (): void {
    $ana = crearVendedora('Ana');
    Paquete::factory()->for(clienteDe($ana))->create();

    $this->actingAs(crearAdministrador());
    Livewire::test(ListPaquetes::class)
        ->assertTableColumnVisible('vendedor.name')
        ->assertSee('Todos los vendedores');

    $this->actingAs($ana);
    Livewire::test(ListPaquetes::class)
        ->assertTableColumnHidden('vendedor.name')
        ->assertDontSee('Todos los vendedores');
});

test('un paquete de un cliente archivado sigue mostrando su nombre', function (): void {
    $cliente = clienteDe(crearVendedora('Ana'), 'Marta Archivada');
    Paquete::factory()->for($cliente)->create();
    $cliente->delete();

    $this->actingAs(crearAdministrador());

    Livewire::test(ListPaquetes::class)->assertSee('Marta Archivada');
});

test('la ficha del cliente usa la misma tabla, sin repetir al cliente', function (): void {
    $ana = crearVendedora('Ana');
    $cliente = clienteDe($ana);
    $paquete = Paquete::factory()->for($cliente)->creadoHace(3)->create();
    $this->actingAs($ana);

    Livewire::test(PaquetesRelationManager::class, ['ownerRecord' => $cliente, 'pageClass' => ViewCliente::class])
        ->assertCanSeeTableRecords([$paquete])
        ->assertTableColumnHidden('cliente.nombre')
        ->assertSee('Vence en 4 días')
        ->callAction(TestAction::make('avanzar')->table($paquete));

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Pagado);
});
