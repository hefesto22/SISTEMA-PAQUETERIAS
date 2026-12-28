<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

use App\WhatsApp\MensajeRechazadoException;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Llamadas a la API de Meta, directo o a través de Kapso, que recibe y
 * contesta lo mismo pero se identifica con su propia clave. Separa los errores definitivos (excepción de
 * rechazo) de los pasajeros (cualquier otra), que la cola vuelve a intentar.
 */
final readonly class ClienteMeta
{
    private const META = 'https://graph.facebook.com';

    private const KAPSO = 'https://api.kapso.ai/meta/whatsapp';

    public function __construct(
        private string $token,
        private string $version,
        public bool $porKapso = false,
    ) {}

    /**
     * @param array<string, mixed> $datos
     *
     * @return array<array-key, mixed>
     */
    public function post(string $ruta, array $datos): array
    {
        return $this->llamar('post', $ruta, $datos);
    }

    /**
     * @param array<string, mixed> $datos
     *
     * @return array<array-key, mixed>
     */
    public function get(string $ruta, array $datos = []): array
    {
        return $this->llamar('get', $ruta, $datos);
    }

    /**
     * @param 'get'|'post' $metodo
     * @param array<string, mixed> $datos
     *
     * @return array<array-key, mixed>
     */
    private function llamar(string $metodo, string $ruta, array $datos): array
    {
        if ($this->token === '') {
            throw new MensajeRechazadoException($this->porKapso
                ? 'Falta configurar la clave de Kapso (WHATSAPP_KAPSO_TOKEN).'
                : 'Falta configurar el token de WhatsApp (WHATSAPP_META_TOKEN).');
        }

        try {
            $respuesta = Http::baseUrl(($this->porKapso ? self::KAPSO : self::META).'/'.$this->version)
                ->when(
                    $this->porKapso,
                    fn (PendingRequest $peticion) => $peticion->withHeader('X-API-Key', $this->token),
                    fn (PendingRequest $peticion) => $peticion->withToken($this->token),
                )
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(20)
                ->{$metodo}($ruta, $datos);
        } catch (ConnectionException $e) {
            // Si ni siquiera se conectó, el mensaje no salió y se puede
            // reintentar. Si se conectó y no contestó, no se sabe: reintentar
            // solo podría mandarle dos veces lo mismo al cliente
            if ($metodo === 'post' && ! self::noSeConecto($e)) {
                throw new MensajeRechazadoException('WhatsApp no respondió a tiempo. Confirma con el cliente antes de reintentar.', previous: $e);
            }

            throw $e;
        }

        /** @var Response $respuesta */
        if ($respuesta->failed()) {
            $this->fallar($respuesta);
        }

        $cuerpo = $respuesta->json();

        return is_array($cuerpo) ? $cuerpo : [];
    }

    private static function noSeConecto(ConnectionException $e): bool
    {
        // Con varias direcciones, cURL avisa "Failed to connect... Timeout was
        // reached" y Guzzle no lo reconoce como una falla al conectarse
        return $e->getPrevious() instanceof ConnectException
            || str_contains($e->getMessage(), 'Failed to connect');
    }

    private function fallar(Response $respuesta): never
    {
        if ($this->porKapso) {
            ErrorDeKapso::revisar($respuesta);
        }

        $codigo = $respuesta->json('error.code');
        $detalle = $respuesta->json('error.error_user_msg')
            ?? $respuesta->json('error.error_data.details')
            ?? $respuesta->json('error.message');

        $detalle = is_string($detalle) ? $detalle : 'sin detalle';

        if (! is_int($codigo) || $respuesta->serverError() || ErrorDeMeta::esPasajero($codigo)) {
            throw new RuntimeException("Meta respondió {$respuesta->status()}: {$detalle}");
        }

        throw new MensajeRechazadoException(ErrorDeMeta::explicar($codigo, $detalle), $codigo);
    }
}
