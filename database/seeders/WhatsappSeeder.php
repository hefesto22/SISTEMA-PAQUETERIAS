<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EstadoPaquete;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappPlantilla;
use App\Models\WhatsappReglaEstado;
use Illuminate\Database\Seeder;

/**
 * Plantillas y reglas de arranque, como en el sistema de referencia. Solo
 * crea lo que falta: volver a correrlo no pisa lo que se editó en el panel.
 */
class WhatsappSeeder extends Seeder
{
    private const PLANTILLAS = [
        WhatsappPlantilla::PAQUETE_LISTO => [
            'nombre' => 'Paquete listo',
            'cuerpo' => "Hola {{cliente.nombre}}, su paquete {{paquete.codigo}} ({{paquete.prendas}}) ya está listo.\n\nTotal: {{paquete.precio}}\nTiene hasta el {{paquete.fecha_vencimiento}} para pagarlo.\n\nGracias por su compra.\n{{negocio.nombre}}",
        ],
        WhatsappPlantilla::PAQUETE_PAGADO => [
            'nombre' => 'Paquete pagado',
            'cuerpo' => "Hola {{cliente.nombre}}, recibimos el pago de {{paquete.precio}} de su paquete {{paquete.codigo}}.\n\nGracias por su compra.\n{{negocio.nombre}}",
        ],
        WhatsappPlantilla::RECORDATORIO_PAGO => [
            'nombre' => 'Recordatorio de pago',
            'cuerpo' => "Hola {{cliente.nombre}}, le recordamos que su paquete {{paquete.codigo}} {{paquete.estado_vencimiento}}.\n\nTotal pendiente: {{paquete.precio}}\n\nSi ya realizó el pago, por favor envíenos el comprobante.\n{{negocio.nombre}}",
        ],
    ];

    public function run(): void
    {
        $ids = [];

        foreach (self::PLANTILLAS as $clave => $datos) {
            $ids[$clave] = WhatsappPlantilla::query()->firstOrCreate(['clave' => $clave], $datos)->getKey();
        }

        $porEstado = [
            EstadoPaquete::Pendiente->value => $ids[WhatsappPlantilla::PAQUETE_LISTO],
            EstadoPaquete::Pagado->value    => $ids[WhatsappPlantilla::PAQUETE_PAGADO],
        ];

        foreach (EstadoPaquete::cases() as $estado) {
            $plantilla = $porEstado[$estado->value] ?? null;

            WhatsappReglaEstado::query()->firstOrCreate(
                ['estado' => $estado],
                ['activa' => $plantilla !== null, 'plantilla_id' => $plantilla],
            );
        }

        if (! WhatsappAjuste::query()->exists()) {
            WhatsappAjuste::query()->create([
                'vencimiento_activo'       => true,
                'vencimiento_plantilla_id' => $ids[WhatsappPlantilla::RECORDATORIO_PAGO],
            ]);
        }

        $this->command?->info('✓ Plantillas y recordatorios de WhatsApp listos (modo de prueba).');
    }
}
