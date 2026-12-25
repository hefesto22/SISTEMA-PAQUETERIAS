<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EstadoPaqueteRegistrado;
use App\Services\AvisosWhatsApp;
use Throwable;

/**
 * Un problema con WhatsApp se reporta, pero nunca impide crear el paquete
 * ni registrar un pago.
 */
final class AvisarEstadoPorWhatsApp
{
    public function __construct(private readonly AvisosWhatsApp $avisos) {}

    public function handle(EstadoPaqueteRegistrado $evento): void
    {
        try {
            $this->avisos->porCambioDeEstado($evento->paquete, $evento->recienCreado);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
