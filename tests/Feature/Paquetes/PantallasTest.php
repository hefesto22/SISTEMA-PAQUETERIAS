<?php

declare(strict_types=1);

use App\Enums\EstadoPaquete;
use App\Filament\Pages\Escritorio;
use App\Filament\Pages\Metricas;
use App\Filament\Pages\NumerosDeWhatsApp;
use App\Filament\Pages\Pagos;
use App\Filament\Pages\RecordatoriosAutomaticos;
use App\Filament\Resources\ActivityLogResource;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Resources\WhatsappEnvios\WhatsappEnvioResource;
use App\Filament\Resources\WhatsappPlantillas\WhatsappPlantillaResource;
use App\Models\Cliente;
use App\Models\Paquete;
use Database\Seeders\WhatsappSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;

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

test('los registros de actividad son solo de administración', function (): void {
    $cliente = Cliente::factory()->create();
    $registro = Activity::query()->whereMorphedTo('subject', $cliente)->firstOrFail();

    $urls = [ActivityLogResource::getUrl('index'), ActivityLogResource::getUrl('view', ['record' => $registro])];

    foreach ($urls as $url) {
        $this->actingAs(crearAdministrador())->get($url)->assertOk();
        $this->actingAs(crearVendedora())->get($url)->assertForbidden();
    }
});

test('un registro de actividad muestra qué cambió', function (): void {
    $this->actingAs(crearAdministrador());

    $paquete = Paquete::factory()->for(Cliente::factory()->deVendedor(crearVendedora('Ana'))->create())->create(['precio' => 2000]);
    $paquete->cambiarEstado(EstadoPaquete::Pagado);

    $registros = Activity::query()->whereMorphedTo('subject', $paquete)->oldest('id')->get();

    $this->get(ActivityLogResource::getUrl('view', ['record' => $registros->first()]))
        ->assertOk()
        ->assertSeeInOrder(['Después', 'Precio', 'L 2,000.00', 'Vendedor', 'Ana']);

    $this->get(ActivityLogResource::getUrl('view', ['record' => $registros->last()]))
        ->assertOk()
        ->assertSeeInOrder(['Antes', 'Estado', 'Pendiente', 'Después', 'Estado', 'Pagado']);
});

/*
 * Filament deja entrar a cualquiera a un recurso sin política: si se agrega
 * uno nuevo y se olvida, falla aquí y no en producción.
 */
test('una vendedora solo tiene los módulos que le tocan', function (): void {
    $this->actingAs(crearVendedora());

    $recursos = collect(Filament::getPanel('admin')->getResources());
    $sinPolitica = $recursos->filter(fn (string $recurso): bool => Gate::getPolicyFor($recurso::getModel()) === null);
    $visibles = $recursos->filter(fn (string $recurso): bool => $recurso::canViewAny());

    expect($sinPolitica->values()->all())->toBe([])
        ->and($visibles->sort()->values()->all())->toBe([
            ClienteResource::class,
            PaqueteResource::class,
            WhatsappEnvioResource::class,
        ]);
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
