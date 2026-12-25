<?php

declare(strict_types=1);

use App\Filament\Pages\NumerosDeWhatsApp;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Services\NumerosWhatsApp;
use Database\Seeders\WhatsappSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->seed(WhatsappSeeder::class);
});

function avisoDeUnPaqueteDe(User $vendedora): WhatsappEnvio
{
    return Paquete::factory()
        ->for(Cliente::factory()->deVendedor($vendedora)->conTelefono())
        ->create()
        ->envios()
        ->sole();
}

test('una vendedora conecta su número y sus avisos salen desde ahí', function (): void {
    $ana = crearVendedora('Ana');
    $this->actingAs($ana);

    Livewire::test(NumerosDeWhatsApp::class)
        ->callTableAction('conectarWhatsApp', $ana, ['telefono' => '+504 9487-2194'])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Número registrado (modo de prueba)');

    expect(avisoDeUnPaqueteDe($ana)->desde)->toBe('94872194')
        ->and(avisoDeUnPaqueteDe(crearVendedora('Berta'))->desde)->toBeNull();
});

test('el aviso sale del número de la vendedora aunque lo cause administración', function (): void {
    $ana = crearVendedora('Ana');
    $administrador = crearAdministrador();
    app(NumerosWhatsApp::class)->conectar($ana, '94872194');
    app(NumerosWhatsApp::class)->conectar($administrador, '33012826');

    $this->actingAs($administrador);

    expect(avisoDeUnPaqueteDe($ana)->desde)->toBe('94872194');
});

test('al desconectar, los avisos dejan de salir de ese número', function (): void {
    $ana = crearVendedora('Ana');
    app(NumerosWhatsApp::class)->conectar($ana, '94872194');
    $this->actingAs($ana);

    Livewire::test(NumerosDeWhatsApp::class)->callTableAction('desconectarWhatsApp', $ana);

    expect($ana->refresh()->estadoWhatsApp())->toBe('Desconectado')
        ->and(avisoDeUnPaqueteDe($ana)->desde)->toBeNull();
});

test('un número no se conecta en dos usuarios, pero sí al quedar libre', function (): void {
    $ana = crearVendedora('Ana');
    $berta = crearVendedora('Berta');
    $numeros = app(NumerosWhatsApp::class);
    $numeros->conectar($ana, '94872194');
    $this->actingAs($berta);

    Livewire::test(NumerosDeWhatsApp::class)
        ->callTableAction('conectarWhatsApp', $berta, ['telefono' => '9487-2194'])
        ->assertHasTableActionErrors(['telefono']);

    $numeros->desconectar($ana);

    Livewire::test(NumerosDeWhatsApp::class)
        ->callTableAction('conectarWhatsApp', $berta, ['telefono' => '9487-2194'])
        ->assertHasNoTableActionErrors();
});

test('no acepta un número incompleto', function (): void {
    $ana = crearVendedora('Ana');
    $this->actingAs($ana);

    Livewire::test(NumerosDeWhatsApp::class)
        ->callTableAction('conectarWhatsApp', $ana, ['telefono' => '9487'])
        ->assertHasTableActionErrors(['telefono']);
});

test('una vendedora solo ve su número y administración ve todos', function (): void {
    $ana = crearVendedora('Ana');
    $berta = crearVendedora('Berta');

    $this->actingAs($ana);
    Livewire::test(NumerosDeWhatsApp::class)
        ->assertCanSeeTableRecords([$ana])
        ->assertCanNotSeeTableRecords([$berta]);

    $this->actingAs(crearAdministrador());
    Livewire::test(NumerosDeWhatsApp::class)->assertCanSeeTableRecords([$ana, $berta]);
});

test('administración conecta el número desde la ficha del usuario', function (): void {
    asegurarRolesDelNegocio();

    foreach (['ViewAny:User', 'View:User', 'Update:User'] as $permiso) {
        Permission::findOrCreate($permiso, 'web');
    }
    $administrador = crearAdministrador();
    $administrador->givePermissionTo(['ViewAny:User', 'View:User', 'Update:User']);
    $this->actingAs($administrador);
    $ana = User::factory()->create(['created_by' => $administrador->id]);
    $ana->assignRole(User::ROL_VENDEDOR);

    Livewire::test(ViewUser::class, ['record' => $ana->getKey()])
        ->assertSee('Sin conectar')
        ->callAction('conectarWhatsApp', ['telefono' => '94872194'])
        ->assertHasNoActionErrors();

    expect($ana->refresh()->estadoWhatsApp())->toBe('Conectado (prueba)');
});
