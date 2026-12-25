<?php

declare(strict_types=1);

use App\Filament\Pages\Escritorio;
use App\Filament\Pages\Metricas;
use App\Filament\Pages\NumerosDeWhatsApp;
use App\Filament\Pages\Pagos;
use App\Filament\Pages\RecordatoriosAutomaticos;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\WhatsappEnvios\WhatsappEnvioResource;
use App\Filament\Resources\WhatsappPlantillas\WhatsappPlantillaResource;
use App\Models\Cliente;
use App\Models\Paquete;
use Database\Seeders\WhatsappSeeder;

/*
 * Abre cada pantalla con datos completos (teléfono, dirección, paquete
 * vencido) para detectar errores que solo aparecen al dibujarla.
 */
test('todas las pantallas abren para administración y para una vendedora', function (): void {
    $this->seed(WhatsappSeeder::class);
    $vendedora = crearVendedora();
    $administrador = crearAdministrador();
    $cliente = Cliente::factory()->deVendedor($vendedora)->conTelefono()->conDireccion()->create();
    $paquete = Paquete::factory()->for($cliente)->vencido(3)->create();

    $urls = [
        Escritorio::getUrl(),
        Pagos::getUrl(),
        Metricas::getUrl(),
        ClienteResource::getUrl('index'),
        ClienteResource::getUrl('create'),
        ClienteResource::getUrl('view', ['record' => $cliente]),
        ClienteResource::getUrl('edit', ['record' => $cliente]),
        PaqueteResource::getUrl('index'),
        PaqueteResource::getUrl('index', ['tab' => 'vencidos']),
        PaqueteResource::getUrl('create'),
        PaqueteResource::getUrl('view', ['record' => $paquete]),
        PaqueteResource::getUrl('edit', ['record' => $paquete]),
        WhatsappEnvioResource::getUrl('index'),
        NumerosDeWhatsApp::getUrl(),
        WhatsappEnvioResource::getUrl('index', ['tab' => 'fallidos']),
    ];

    foreach ([$administrador, $vendedora] as $usuario) {
        $this->actingAs($usuario);

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }
});

test('la configuración de WhatsApp es solo de administración', function (): void {
    $this->seed(WhatsappSeeder::class);

    $urls = [RecordatoriosAutomaticos::getUrl(), WhatsappPlantillaResource::getUrl('index')];

    foreach ($urls as $url) {
        $this->actingAs(crearAdministrador())->get($url)->assertOk();
        $this->actingAs(crearVendedora())->get($url)->assertForbidden();
    }
});

test('la dirección muestra el nombre del departamento', function (): void {
    $cliente = Cliente::factory()->create();
    $cliente->direcciones()->create([
        'departamento' => 'CP',
        'ciudad'       => 'Santa Rosa de Copán',
        'direccion'    => 'Barrio El Centro',
        'es_principal' => true,
    ]);

    expect($cliente->direcciones()->sole()->resumen())->toBe('Barrio El Centro, Santa Rosa de Copán, Copán');
});
