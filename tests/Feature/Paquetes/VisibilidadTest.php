<?php

declare(strict_types=1);

use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Paquetes\Pages\ListPaquetes;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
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
