<?php

declare(strict_types=1);

namespace App\WhatsApp;

/**
 * Por dónde salen los mensajes. Se elige con WHATSAPP_CANAL: "simulado" no
 * le manda nada a nadie y "meta" usa la API oficial de WhatsApp.
 */
interface CanalWhatsApp
{
    /**
     * @return string Identificador del mensaje en el proveedor
     *
     * @throws MensajeRechazadoException Si no tiene caso reintentar
     */
    public function enviar(MensajeSaliente $mensaje): string;

    /**
     * true si los mensajes no le llegan a nadie.
     */
    public function esSimulado(): bool;
}
