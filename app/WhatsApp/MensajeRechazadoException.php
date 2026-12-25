<?php

declare(strict_types=1);

namespace App\WhatsApp;

use App\Domain\Exceptions\GrupoOlympoException;

/**
 * El proveedor rechazó el mensaje y reintentar no lo va a arreglar
 * (por ejemplo, el número no tiene WhatsApp).
 */
final class MensajeRechazadoException extends GrupoOlympoException {}
