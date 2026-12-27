<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

use App\Models\WhatsappNumero;
use App\Models\WhatsappPlantilla;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\MensajeSaliente;
use RuntimeException;

/**
 * El canal real: la API oficial de WhatsApp (Cloud API). Para escribirle
 * primero a un cliente Meta exige una plantilla aprobada.
 */
final readonly class CanalMeta implements CanalWhatsApp
{
    /**
     * @param string $numeroGeneral Phone Number ID para los vendedores sin número propio
     * @param list<string> $soloA Si no está vacía, únicos teléfonos a los que se les manda
     */
    public function __construct(
        private ClienteMeta $cliente,
        private string $numeroGeneral,
        private string $idioma,
        private array $soloA,
        private bool $enProduccion,
    ) {}

    public function enviar(MensajeSaliente $mensaje): string
    {
        $this->revisarDestinatario($mensaje->telefono);
        $this->revisarPlantilla($mensaje->plantilla);

        $plantilla = [
            'name'     => $mensaje->plantilla,
            'language' => ['code' => $this->idioma],
        ];

        if ($mensaje->parametros !== []) {
            $plantilla['components'] = [[
                'type'       => 'body',
                'parameters' => array_map(
                    fn (string $variable, string $valor): array => [
                        'type'           => 'text',
                        'parameter_name' => TextoMeta::nombre($variable),
                        'text'           => TextoMeta::valor($valor),
                    ],
                    array_keys($mensaje->parametros),
                    array_values($mensaje->parametros),
                ),
            ]];
        }

        $respuesta = $this->cliente->post($this->numeroDe($mensaje->desde).'/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $mensaje->telefono,
            'type'              => 'template',
            'template'          => $plantilla,
        ]);

        $id = data_get($respuesta, 'messages.0.id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Meta aceptó el mensaje sin devolver su identificador.');
        }

        return $id;
    }

    public function esSimulado(): bool
    {
        return false;
    }

    /**
     * Fuera de producción los clientes son de prueba, pero sus teléfonos
     * pueden ser de alguien: sin una lista de permitidos no sale nada.
     */
    private function revisarDestinatario(string $telefono): void
    {
        if ($this->soloA === [] && ! $this->enProduccion) {
            throw new MensajeRechazadoException('Fuera de producción solo se envía a los números de WHATSAPP_SOLO_A.');
        }

        if ($this->soloA !== [] && ! in_array($telefono, $this->soloA, true)) {
            throw new MensajeRechazadoException('No se envió: este número no está en WHATSAPP_SOLO_A.');
        }
    }

    private function revisarPlantilla(string $clave): void
    {
        $plantilla = WhatsappPlantilla::query()->where('clave', $clave)->first();

        if ($plantilla?->estaAprobadaPorMeta() !== true) {
            throw new MensajeRechazadoException('Meta todavía no aprueba el texto actual de esta plantilla.');
        }
    }

    private function numeroDe(?string $desde): string
    {
        $propio = $desde === null
            ? null
            : WhatsappNumero::query()->conectados()->where('telefono', $desde)->value('meta_id');

        $numero = is_string($propio) ? $propio : $this->numeroGeneral;

        if ($numero === '') {
            throw new MensajeRechazadoException('El vendedor no tiene un número conectado y falta el número general (WHATSAPP_META_NUMERO_ID).');
        }

        return $numero;
    }
}
