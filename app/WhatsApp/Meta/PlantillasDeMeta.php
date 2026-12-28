<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

use App\Enums\EstadoPlantillaMeta;
use App\Models\WhatsappPlantilla;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\VariablesDePlantilla;

/**
 * Mantiene las plantillas del panel iguales a las de Meta: manda a revisión
 * las nuevas o cambiadas y trae el resultado.
 */
final readonly class PlantillasDeMeta
{
    public function __construct(
        private ClienteMeta $cliente,
        private string $cuenta,
        private string $idioma,
    ) {}

    /**
     * @return array{enviadas: list<string>, problemas: array<string, string>}
     */
    public function sincronizar(): array
    {
        if ($this->cuenta === '') {
            throw new MensajeRechazadoException('Falta la cuenta de WhatsApp Business ('.($this->cliente->porKapso ? 'WHATSAPP_KAPSO_CUENTA_ID' : 'WHATSAPP_META_CUENTA_ID').').');
        }

        $enMeta = $this->enMeta();
        $enviadas = [];
        $problemas = [];

        foreach (WhatsappPlantilla::query()->activas()->orderBy('id')->get() as $plantilla) {
            $this->guardarLoDeMeta($plantilla, $enMeta[$plantilla->clave] ?? null);

            if ($plantilla->meta_cuerpo === TextoMeta::cuerpo($plantilla->cuerpo)) {
                continue;
            }

            try {
                $this->enviarARevision($plantilla);
                $enviadas[] = $plantilla->nombre;
            } catch (MensajeRechazadoException $e) {
                $problemas[$plantilla->nombre] = $e->getMessage();
            }
        }

        return ['enviadas' => $enviadas, 'problemas' => $problemas];
    }

    /**
     * Las plantillas que Meta tiene en nuestro idioma, por nombre.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function enMeta(): array
    {
        $respuesta = $this->cliente->get("{$this->cuenta}/message_templates", [
            'limit' => 100,
            // Kapso no permite elegir los campos: siempre los manda todos
            ...($this->cliente->porKapso ? [] : ['fields' => 'id,name,language,status,rejected_reason,components']),
        ]);

        $plantillas = [];

        foreach ((array) ($respuesta['data'] ?? []) as $plantilla) {
            if (is_array($plantilla) && is_string($plantilla['name'] ?? null) && ($plantilla['language'] ?? null) === $this->idioma) {
                $plantillas[$plantilla['name']] = $plantilla;
            }
        }

        return $plantillas;
    }

    /**
     * @param array<array-key, mixed>|null $enMeta
     */
    private function guardarLoDeMeta(WhatsappPlantilla $plantilla, ?array $enMeta): void
    {
        if ($enMeta === null) {
            $plantilla->update(['meta_id' => null, 'meta_estado' => null, 'meta_cuerpo' => null, 'meta_motivo' => null]);

            return;
        }

        $cuerpo = null;

        foreach ((array) ($enMeta['components'] ?? []) as $componente) {
            if (is_array($componente) && ($componente['type'] ?? null) === 'BODY') {
                $cuerpo = $componente['text'] ?? null;
            }
        }

        $motivo = $enMeta['rejected_reason'] ?? null;

        $plantilla->update([
            'meta_id'     => $enMeta['id'] ?? null,
            'meta_estado' => EstadoPlantillaMeta::desdeMeta($enMeta['status'] ?? null),
            'meta_cuerpo' => is_string($cuerpo) ? $cuerpo : null,
            'meta_motivo' => $motivo === 'NONE' ? null : $motivo,
        ]);
    }

    private function enviarARevision(WhatsappPlantilla $plantilla): void
    {
        $problema = TextoMeta::problema($plantilla->cuerpo);

        if ($problema !== null) {
            throw new MensajeRechazadoException($problema);
        }

        $cuerpo = TextoMeta::cuerpo($plantilla->cuerpo);
        $datos = [
            'name'             => $plantilla->clave,
            'language'         => $this->idioma,
            'category'         => 'UTILITY',
            'parameter_format' => 'NAMED',
            'components'       => [$this->componente($plantilla->cuerpo, $cuerpo)],
        ];

        if ($plantilla->meta_id !== null) {
            if ($plantilla->meta_estado?->sePuedeEditar() !== true) {
                throw new MensajeRechazadoException('Meta todavía está revisando la versión anterior; intenta de nuevo cuando termine.');
            }

            $this->cliente->porKapso
                ? $this->cliente->post("{$this->cuenta}/message_templates?hsm_id={$plantilla->meta_id}", $datos)
                : $this->cliente->post($plantilla->meta_id, ['components' => $datos['components']]);

            $plantilla->update([
                'meta_estado' => EstadoPlantillaMeta::Pendiente,
                'meta_cuerpo' => $cuerpo,
                'meta_motivo' => null,
            ]);

            return;
        }

        $creada = $this->cliente->post("{$this->cuenta}/message_templates", $datos);

        $plantilla->update([
            'meta_id'     => $creada['id'] ?? null,
            'meta_estado' => EstadoPlantillaMeta::desdeMeta($creada['status'] ?? null),
            'meta_cuerpo' => $cuerpo,
            'meta_motivo' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function componente(string $original, string $cuerpo): array
    {
        $ejemplos = array_map(
            fn (string $variable): array => [
                'param_name' => TextoMeta::nombre($variable),
                'example'    => VariablesDePlantilla::DISPONIBLES[$variable],
            ],
            VariablesDePlantilla::usadas($original),
        );

        return [
            'type' => 'BODY',
            'text' => $cuerpo,
            ...($ejemplos === [] ? [] : ['example' => ['body_text_named_params' => $ejemplos]]),
        ];
    }
}
