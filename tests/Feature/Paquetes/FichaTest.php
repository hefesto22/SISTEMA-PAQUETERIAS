<?php

declare(strict_types=1);

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Filament\Resources\Paquetes\Pages\ViewPaquete;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\WhatsappEnvio;
use App\Support\FichaPaquete;
use Database\Seeders\WhatsappSeeder;
use Livewire\Livewire;

/*
 * La ficha de un paquete: en qué paso va, cómo va el pago, qué botón sigue y
 * su actividad.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-28 12:00:00');
});

/**
 * Creado hace N días, así que vence a los 7 (más la gracia).
 */
function paqueteCreadoHace(int $dias, int $gracia = 0): Paquete
{
    return Paquete::factory()
        ->for(Cliente::factory()->conTelefono()->deVendedor(crearVendedora('Ana'))->create(['nombre' => 'Jesús López']))
        ->conGracia($gracia)
        ->creadoHace($dias)
        ->create(['precio' => 1350, 'cantidad_prendas' => 6]);
}

/**
 * @return list<string>
 */
function titulosDeLosPasos(Paquete $paquete): array
{
    return array_column((new FichaPaquete($paquete))->pasos(), 'titulo');
}

test('los pasos y el pago se cuentan según el estado', function (): void {
    $paquete = paqueteCreadoHace(3);
    $ficha = new FichaPaquete($paquete);

    expect(titulosDeLosPasos($paquete))->toBe(['Paquete listo', 'Falta el pago', 'Despacho'])
        ->and($ficha->pasos()[1]['detalle'])->toBe('Vence el 1 ene 2027')
        ->and($ficha->etiquetaDelTotal())->toBe('Total por cobrar')
        ->and($ficha->comoVaElPago())->toBe(['texto' => 'Vence en 4 días', 'color' => 'gray']);

    $paquete->cambiarEstado(EstadoPaquete::Pagado);

    expect(titulosDeLosPasos($paquete))->toBe(['Paquete listo', 'Pagado', 'Falta el despacho'])
        ->and($ficha->pasos()[1])->toMatchArray(['detalle' => '28 dic', 'hora' => '12:00 p. m.', 'color' => 'success'])
        ->and($ficha->etiquetaDelTotal())->toBe('Total cobrado')
        ->and($ficha->comoVaElPago()['texto'])->toBe('Pagó 4 días antes de vencer');

    $paquete->cambiarEstado(EstadoPaquete::Despachado);

    expect(titulosDeLosPasos($paquete))->toBe(['Paquete listo', 'Pagado', 'Despachado']);

    $abandonado = paqueteCreadoHace(40);
    $abandonado->cambiarEstado(EstadoPaquete::Abandonado);

    expect(titulosDeLosPasos($abandonado))->toBe(['Paquete listo', 'Abandonado', 'Despacho'])
        ->and((new FichaPaquete($abandonado))->comoVaElPago()['texto'])->toBe('Nadie lo reclamó');
});

test('el vencimiento se dice en palabras', function (int $creadoHace, string $texto, string $color): void {
    expect((new FichaPaquete(paqueteCreadoHace($creadoHace)))->comoVaElPago())->toBe(['texto' => $texto, 'color' => $color]);
})->with([
    'vence hoy'         => [7, 'Vence hoy', 'warning'],
    'vence mañana'      => [6, 'Vence mañana', 'warning'],
    'venció ayer'       => [8, '1 día de atraso', 'danger'],
    'venció hace mucho' => [28, '21 días de atraso', 'danger'],
]);

test('pagar tarde o el mismo día del vencimiento también se dice', function (int $creadoHace, string $texto): void {
    $paquete = paqueteCreadoHace($creadoHace);
    $paquete->cambiarEstado(EstadoPaquete::Pagado);

    expect((new FichaPaquete($paquete))->comoVaElPago()['texto'])->toBe($texto);
})->with([
    'tarde'        => [10, 'Pagó con 3 días de atraso'],
    'el mismo día' => [7, 'Pagó el día que vencía'],
]);

test('el botón principal es el paso que sigue', function (): void {
    $this->seed(WhatsappSeeder::class);
    $this->actingAs(crearAdministrador());

    $paquete = paqueteCreadoHace(28);

    $ficha = Livewire::test(ViewPaquete::class, ['record' => $paquete->getKey()])
        ->assertSee(['Vencido hace 21 días', 'L 1,350.00', 'Jesús López', '6 prendas', 'Dar más días de gracia'])
        ->assertActionVisible('recordatorio')
        ->assertActionHidden('cambiarEstado')
        ->assertActionVisible('cambiarAOtroEstado')
        ->assertActionHasLabel('avanzar', 'Registrar pago')
        ->mountAction('avanzar')
        ->assertMountedActionModalSee('L 1,350.00 de Jesús López. Se le avisa por WhatsApp.')
        ->setActionData(['nota' => 'Pagó por transferencia'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Pagado);

    $ficha->assertSee(['Total cobrado', 'Marcado como pagado', 'Nota: Pagó por transferencia', 'Aviso de pago recibido'])
        ->assertDontSee('Dar más días de gracia')
        ->assertActionHidden('recordatorio')
        ->assertActionVisible('cambiarEstado')
        ->assertActionHasLabel('avanzar', 'Marcar como despachado')
        ->callAction('avanzar');

    expect($paquete->refresh()->estado)->toBe(EstadoPaquete::Despachado);

    $ficha->assertActionHidden('avanzar')->assertActionVisible('cambiarEstado');
});

test('la actividad junta mensajes y cambios, y un mensaje fallido se reintenta ahí mismo', function (): void {
    $this->seed(WhatsappSeeder::class);
    $this->actingAs(crearAdministrador());

    $paquete = paqueteCreadoHace(3);
    $fallido = WhatsappEnvio::query()->where('paquete_id', $paquete->id)->sole();
    $fallido->update(['estado' => EstadoEnvio::Fallido, 'error' => 'El número no tiene WhatsApp.']);

    Livewire::test(ViewPaquete::class, ['record' => $paquete->getKey()])
        ->assertSee(['Aviso de paquete listo', 'El WhatsApp no salió', 'El número no tiene WhatsApp.', 'Paquete creado', 'Reintentar'])
        ->callAction('reintentarEnvio', arguments: ['envio' => $fallido->id])
        ->assertDontSee('Reintentar');

    expect($fallido->refresh()->estado)->toBe(EstadoEnvio::Enviado);
});

test('desde una ficha no se reintenta el mensaje de otro paquete', function (): void {
    $this->seed(WhatsappSeeder::class);
    $ana = crearVendedora('Ana');
    $propio = Paquete::factory()->for(Cliente::factory()->conTelefono()->deVendedor($ana)->create())->create();
    $ajeno = paqueteCreadoHace(3);
    $envio = $ajeno->envios()->firstOrFail();
    $envio->update(['estado' => EstadoEnvio::Fallido]);

    $this->actingAs($ana);

    Livewire::test(ViewPaquete::class, ['record' => $propio->getKey()])
        ->callAction('reintentarEnvio', arguments: ['envio' => $envio->id])
        ->assertNotFound();

    expect($envio->refresh()->estado)->toBe(EstadoEnvio::Fallido);
});

test('un recordatorio dice quién lo mandó y desde qué número', function (): void {
    $administrador = crearAdministrador();
    $paquete = paqueteCreadoHace(3);

    $paquete->envios()->create([
        'user_id'         => $administrador->id,
        'plantilla_clave' => 'recordatorio_pago',
        'mensaje'         => 'Hola',
        'telefono'        => '94872195',
        'desde'           => '33012826',
        'motivo'          => MotivoEnvio::Manual,
        'estado'          => EstadoEnvio::Enviado,
        'simulado'        => false,
        'enviado_at'      => now(),
    ]);

    expect((new FichaPaquete($paquete))->actividad()[0])
        ->toMatchArray([
            'titulo'  => 'Recordatorio de pago',
            'detalle' => 'WhatsApp enviado a +504 9487-2195 desde +504 3301-2826 por Administración',
        ]);
});

test('"Volver a Paquetes" regresa a la lista como estaba', function (): void {
    $this->actingAs(crearAdministrador());
    $paquete = paqueteCreadoHace(3);
    $lista = PaqueteResource::urlDePestana('vencidos');
    $ficha = PaqueteResource::getUrl('view', ['record' => $paquete]);

    $this->from($lista)->get($ficha)->assertSee(e($lista), false);
    $this->from('https://otro-sitio.test/paquetes?x=1')->get($ficha)->assertDontSee('otro-sitio.test');
});

test('la ficha abre aunque el cliente esté archivado', function (): void {
    $this->actingAs(crearAdministrador());
    $paquete = paqueteCreadoHace(3);
    $paquete->cliente->delete();

    $this->get(PaqueteResource::getUrl('view', ['record' => $paquete]))->assertOk()->assertSee('Jesús López');
});
