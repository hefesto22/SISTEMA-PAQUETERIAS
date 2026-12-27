<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EstadoEnvio;
use App\Models\WhatsappEnvio;
use App\WhatsApp\Meta\ErrorDeMeta;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Aplica un aviso de WhatsApp (enviado, entregado, leído o fallido) al
 * envío que le corresponde.
 */
final class ActualizarEstadoDeEnvio implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly string $externoId,
        public readonly string $estado,
        public readonly int $momento,
        public readonly ?int $errorCodigo = null,
        public readonly string $errorDetalle = '',
    ) {}

    public function handle(): void
    {
        $encontrado = DB::transaction(function (): bool {
            $envio = WhatsappEnvio::query()->where('externo_id', $this->externoId)->lockForUpdate()->first();

            if ($envio === null) {
                return false;
            }

            $this->aplicar($envio);

            return true;
        });

        // El aviso puede ganarle a nuestro propio registro del envío. Si
        // después de varios intentos no aparece, el mensaje no es de aquí.
        if (! $encontrado && $this->attempts() < $this->tries) {
            $this->release(10);
        }
    }

    private function aplicar(WhatsappEnvio $envio): void
    {
        if ($this->estado === 'failed') {
            // Uno ya entregado no puede fallar después
            if (! EstadoEnvio::Enviado->esAnteriorA($envio->estado)) {
                $envio->marcarFallido(ErrorDeMeta::explicar($this->errorCodigo ?? -1, $this->errorDetalle));
            }

            return;
        }

        $nuevo = match ($this->estado) {
            'delivered' => EstadoEnvio::Entregado,
            'read'      => EstadoEnvio::Leido,
            default     => null,
        };

        if ($nuevo === null) {
            return;
        }

        $momento = CarbonImmutable::createFromTimestamp($this->momento, config()->string('app.timezone'));

        $envio->update([
            'error'        => null,
            'entregado_at' => $envio->entregado_at ?? $momento,
            'leido_at'     => $nuevo === EstadoEnvio::Leido ? $momento : $envio->leido_at,
            'estado'       => $envio->estado->esAnteriorA($nuevo) ? $nuevo : $envio->estado,
        ]);
    }
}
