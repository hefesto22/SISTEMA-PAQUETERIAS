<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

use App\WhatsApp\MensajeRechazadoException;
use Illuminate\Http\Client\Response;

/**
 * Los errores propios de Kapso (su clave, su saldo, su número de prueba).
 * Los de WhatsApp vienen igual que en Meta y los explica ErrorDeMeta.
 */
final class ErrorDeKapso
{
    /**
     * @throws MensajeRechazadoException Si el error es de Kapso y no tiene caso reintentar
     */
    public static function revisar(Response $respuesta): void
    {
        $error = $respuesta->json('error');
        $detalle = is_string($error) ? $error : $respuesta->json('error.message');
        $detalle = is_string($detalle) ? $detalle : '';

        $explicacion = match (true) {
            $respuesta->unauthorized()                => 'La clave de Kapso no es válida: revisa WHATSAPP_KAPSO_TOKEN.',
            $respuesta->paymentRequired()             => 'Kapso no pudo cobrar la tarifa de Meta: revisa el saldo o la tarjeta de la cuenta.',
            str_contains($detalle, 'sandbox session') => 'Ese teléfono no tiene activa la prueba de Kapso: manda el código de Sandbox desde ese WhatsApp.',
            $respuesta->notFound()                    => 'Kapso no encuentra ese número: revisa WHATSAPP_KAPSO_NUMERO_ID.',
            // Se arreglan solos: Kapso sigue con el mensaje anterior a ese cliente (409) o va muy rápido (429)
            $respuesta->conflict(), $respuesta->tooManyRequests(), ! is_string($error) => null,
            $respuesta->clientError()                                                  => 'Kapso rechazó el mensaje: '.$detalle,
            default                                                                    => null,
        };

        if ($explicacion !== null) {
            throw new MensajeRechazadoException($explicacion);
        }
    }
}
