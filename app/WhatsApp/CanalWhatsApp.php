<?php

declare(strict_types=1);

namespace App\WhatsApp;

/**
 * Por dónde salen los mensajes. Hoy solo existe el canal simulado; cuando
 * se conecte la cuenta de WhatsApp Business se agrega aquí la implementación
 * real y se elige en config/paqueteria.php, sin tocar el resto del sistema.
 */
interface CanalWhatsApp
{
    /**
     * @param string $telefono Con código de país y solo dígitos: 50494872194
     *
     * @return string Identificador del mensaje en el proveedor
     *
     * @throws MensajeRechazadoException Si no tiene caso reintentar
     */
    public function enviar(string $telefono, string $mensaje): string;

    /**
     * true si los mensajes no le llegan a nadie.
     */
    public function esSimulado(): bool;
}
