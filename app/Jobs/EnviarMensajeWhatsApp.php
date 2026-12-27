<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EstadoEnvio;
use App\Models\ClienteTelefono;
use App\Models\WhatsappEnvio;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\MensajeSaliente;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Entrega un mensaje al canal. Un rechazo definitivo no se reintenta;
 * una falla pasajera (sin conexión, límite de velocidad) sí, tres veces.
 */
final class EnviarMensajeWhatsApp implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly WhatsappEnvio $envio) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(CanalWhatsApp $canal): void
    {
        // Ya lo procesó otro intento
        if ($this->envio->estado !== EstadoEnvio::EnCola) {
            return;
        }

        try {
            $externoId = $canal->enviar(new MensajeSaliente(
                telefono: ClienteTelefono::internacional($this->envio->telefono),
                texto: $this->envio->mensaje,
                plantilla: $this->envio->plantilla_clave,
                desde: $this->envio->desde,
                parametros: $this->envio->parametros ?? [],
            ));
        } catch (MensajeRechazadoException $e) {
            $this->envio->marcarFallido($e->getMessage());

            return;
        }

        $this->envio->update([
            'estado'     => EstadoEnvio::Enviado,
            'externo_id' => $externoId,
            'simulado'   => $canal->esSimulado(),
            'enviado_at' => now(),
            'error'      => null,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        $this->envio->marcarFallido('No se pudo conectar con WhatsApp después de varios intentos.');
    }
}
