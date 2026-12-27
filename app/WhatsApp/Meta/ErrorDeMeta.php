<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

/**
 * Los errores de WhatsApp explicados para quien usa el sistema.
 *
 * @see https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes
 */
final class ErrorDeMeta
{
    /** Se arreglan solos: vale la pena volver a intentar. */
    private const PASAJEROS = [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 131057, 133004];

    private const MENSAJES = [
        0      => 'La conexión con WhatsApp venció: hay que poner un token nuevo.',
        10     => 'El token de WhatsApp no tiene permiso para enviar mensajes.',
        190    => 'La conexión con WhatsApp venció: hay que poner un token nuevo.',
        368    => 'Meta bloqueó temporalmente la cuenta por incumplir sus políticas.',
        130472 => 'WhatsApp no entregó el mensaje a este cliente.',
        131005 => 'El token de WhatsApp no tiene permiso para enviar mensajes.',
        131021 => 'El cliente tiene el mismo número desde el que se envía.',
        131026 => 'No se pudo entregar: el número no tiene WhatsApp o no puede recibir el mensaje.',
        131030 => 'Ese número no está en la lista de prueba de Meta.',
        131031 => 'Meta tiene restringida la cuenta de WhatsApp: revisa la verificación del negocio.',
        131037 => 'Meta todavía no aprueba el nombre visible del número.',
        131042 => 'Falta un método de pago en la cuenta de WhatsApp.',
        131045 => 'El número que envía no está registrado en WhatsApp.',
        131048 => 'WhatsApp limitó este número porque varios clientes lo marcaron como spam.',
        131049 => 'WhatsApp no lo entregó para no saturar al cliente de mensajes.',
        132000 => 'Los datos no coinciden con la plantilla aprobada por Meta.',
        132001 => 'La plantilla no existe en Meta o todavía no está aprobada.',
        132007 => 'La plantilla incumple las políticas de WhatsApp.',
        132012 => 'Los datos no coinciden con la plantilla aprobada por Meta.',
        132015 => 'Meta pausó la plantilla por mala calidad.',
        132016 => 'Meta desactivó la plantilla por mala calidad.',
        133010 => 'El número que envía no está registrado en WhatsApp.',
    ];

    public static function esPasajero(int $codigo): bool
    {
        return in_array($codigo, self::PASAJEROS, true);
    }

    public static function explicar(int $codigo, string $original): string
    {
        return (self::MENSAJES[$codigo] ?? 'WhatsApp rechazó el mensaje: '.$original)." ({$codigo})";
    }
}
