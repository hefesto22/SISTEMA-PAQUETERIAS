<?php

declare(strict_types=1);

use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Filament\Pages\RecordatoriosAutomaticos;
use App\Filament\Resources\Paquetes\Pages\ViewPaquete;
use App\Filament\Resources\WhatsappEnvios\Pages\ListWhatsappEnvios;
use App\Filament\Resources\WhatsappPlantillas\Pages\ManageWhatsappPlantillas;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappPlantilla;
use App\Models\WhatsappReglaEstado;
use Database\Seeders\WhatsappSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(WhatsappSeeder::class);
});

function paqueteDe(User $vendedora): Paquete
{
    return Paquete::factory()
        ->for(Cliente::factory()->deVendedor($vendedora)->conTelefono())
        ->create();
}

test('el botón de recordatorio deja el envío a nombre de quien lo mandó', function (): void {
    $vendedora = crearVendedora();
    $paquete = paqueteDe($vendedora);
    $this->actingAs($vendedora);

    Livewire::test(ViewPaquete::class, ['record' => $paquete->getKey()])
        ->callAction('recordatorio')
        ->assertNotified('Recordatorio registrado (modo de prueba)');

    $envio = $paquete->envios()->manuales()->sole();

    expect($envio->user_id)->toBe($vendedora->id)
        ->and($envio->plantilla_clave)->toBe(WhatsappPlantilla::RECORDATORIO_PAGO)
        ->and($envio->motivo)->toBe(MotivoEnvio::Manual);
});

test('un paquete ya pagado no tiene botón de recordatorio', function (): void {
    $vendedora = crearVendedora();
    $paquete = paqueteDe($vendedora);
    $paquete->cambiarEstado(EstadoPaquete::Pagado);
    $this->actingAs($vendedora);

    Livewire::test(ViewPaquete::class, ['record' => $paquete->getKey()])
        ->assertActionHidden('recordatorio');
});

test('una vendedora solo ve los envíos de sus paquetes', function (): void {
    $ana = crearVendedora('Ana');
    $suyo = paqueteDe($ana)->envios()->sole();
    $ajeno = paqueteDe(crearVendedora('Berta'))->envios()->sole();

    $this->actingAs($ana);
    Livewire::test(ListWhatsappEnvios::class)
        ->assertCanSeeTableRecords([$suyo])
        ->assertCanNotSeeTableRecords([$ajeno]);

    $this->actingAs(crearAdministrador());
    Livewire::test(ListWhatsappEnvios::class)
        ->assertCanSeeTableRecords([$suyo, $ajeno]);
});

test('administración cambia la hora, los días y las reglas', function (): void {
    $this->actingAs(crearAdministrador());
    $recordatorio = WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::RECORDATORIO_PAGO)->sole();

    Livewire::test(RecordatoriosAutomaticos::class)
        ->fillForm([
            'vencimiento_hora'                => '14:30',
            'vencimiento_dias'                => ['1', '-1'],
            'estados.pagado.activa'           => false,
            'estados.despachado.activa'       => true,
            'estados.despachado.plantilla_id' => $recordatorio->getKey(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $ajuste = WhatsappAjuste::query()->sole();

    expect($ajuste->vencimiento_hora)->toBe('14:30')
        ->and($ajuste->vencimiento_dias)->toBe([-1, 1])
        ->and(WhatsappReglaEstado::query()->where('activa', true)->orderBy('id')->get()->map(fn (WhatsappReglaEstado $regla): string => $regla->estado->value)->all())
        ->toBe(['pendiente', 'despachado']);
});

test('una regla activa necesita plantilla', function (): void {
    $this->actingAs(crearAdministrador());

    Livewire::test(RecordatoriosAutomaticos::class)
        ->fillForm(['estados.abandonado.activa' => true])
        ->call('save')
        ->assertHasFormErrors(['estados.abandonado.plantilla_id' => 'required']);
});

test('una plantilla con una variable mal escrita no se guarda', function (): void {
    $this->actingAs(crearAdministrador());
    $plantilla = WhatsappPlantilla::query()->firstOrFail();

    Livewire::test(ManageWhatsappPlantillas::class)
        ->callTableAction('edit', $plantilla, ['cuerpo' => 'Hola {{cliente.nombe}}'])
        ->assertHasTableActionErrors(['cuerpo']);

    expect($plantilla->refresh()->cuerpo)->not->toContain('nombe');
});
