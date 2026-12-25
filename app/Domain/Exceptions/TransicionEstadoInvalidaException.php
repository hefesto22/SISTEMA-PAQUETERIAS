<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Enums\EstadoPaquete;

/**
 * Se lanza cuando se intenta mover un paquete a un estado que su ciclo de
 * vida no permite (por ejemplo, de Despachado a Pendiente).
 */
final class TransicionEstadoInvalidaException extends GrupoOlympoException
{
    public function __construct(
        public readonly EstadoPaquete $desde,
        public readonly EstadoPaquete $hacia,
    ) {
        parent::__construct(sprintf(
            'Un paquete %s no puede pasar a %s.',
            mb_strtolower($desde->getLabel()),
            mb_strtolower($hacia->getLabel()),
        ));
    }
}
