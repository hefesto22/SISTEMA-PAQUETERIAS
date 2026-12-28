<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\EstadoPlantillaMeta;
use App\Jobs\ActualizarEstadoDeEnvio;
use App\Models\WhatsappPlantilla;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Aquí avisa Meta (o Kapso, que reenvía lo mismo) qué pasó con cada mensaje y con la revisión de las
 * plantillas. La dirección es pública: lo que no venga firmado se rechaza.
 */
final class WebhookWhatsAppController
{
    /**
     * Meta comprueba la dirección una vez, al configurarla.
     */
    public function verificar(Request $request): Response
    {
        $esperado = config()->string('paqueteria.whatsapp.meta.verificacion');

        // PHP convierte los puntos de "hub.verify_token" en guion bajo
        abort_unless(
            $esperado !== ''
                && $request->query('hub_mode') === 'subscribe'
                && hash_equals($esperado, (string) $request->string('hub_verify_token')),
            403,
        );

        return response((string) $request->string('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function recibir(Request $request): Response
    {
        abort_unless($this->estaFirmado($request), 403);

        foreach ((array) $request->json('entry') as $entrada) {
            foreach ((array) data_get($entrada, 'changes') as $cambio) {
                match (data_get($cambio, 'field')) {
                    'messages'                       => $this->mensajes((array) data_get($cambio, 'value.statuses')),
                    'message_template_status_update' => $this->plantilla((array) data_get($cambio, 'value')),
                    default                          => null,
                };
            }
        }

        return response()->noContent(200);
    }

    private function estaFirmado(Request $request): bool
    {
        [$ajuste, $cabecera, $prefijo] = config()->string('paqueteria.whatsapp.canal') === 'kapso'
            ? ['kapso', 'X-Webhook-Signature', '']
            : ['meta', 'X-Hub-Signature-256', 'sha256='];

        $secreto = config()->string("paqueteria.whatsapp.{$ajuste}.app_secret");
        $firma = $prefijo.hash_hmac('sha256', $request->getContent(), $secreto);

        return $secreto !== '' && hash_equals($firma, (string) $request->header($cabecera));
    }

    /**
     * @param array<array-key, mixed> $estados
     */
    private function mensajes(array $estados): void
    {
        foreach ($estados as $estado) {
            $id = data_get($estado, 'id');
            $nombre = data_get($estado, 'status');

            if (! is_string($id) || ! is_string($nombre)) {
                continue;
            }

            $momento = data_get($estado, 'timestamp');
            $codigo = data_get($estado, 'errors.0.code');
            $detalle = data_get($estado, 'errors.0.error_data.details') ?? data_get($estado, 'errors.0.title');

            ActualizarEstadoDeEnvio::dispatch(
                $id,
                $nombre,
                is_numeric($momento) ? (int) $momento : (int) now()->timestamp,
                is_numeric($codigo) ? (int) $codigo : null,
                is_string($detalle) ? $detalle : '',
            );
        }
    }

    /**
     * @param array<array-key, mixed> $aviso
     */
    private function plantilla(array $aviso): void
    {
        $id = $aviso['message_template_id'] ?? null;

        if (! is_int($id) && ! is_string($id)) {
            return;
        }

        $motivo = $aviso['reason'] ?? null;

        WhatsappPlantilla::query()->where('meta_id', (string) $id)->first()?->update([
            'meta_estado' => EstadoPlantillaMeta::desdeMeta($aviso['event'] ?? null),
            'meta_motivo' => is_string($motivo) && $motivo !== 'NONE' ? $motivo : null,
        ]);
    }
}
