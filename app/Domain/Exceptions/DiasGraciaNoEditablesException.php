<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

/**
 * Los días de gracia solo se pueden cambiar mientras el paquete esté pendiente.
 */
final class DiasGraciaNoEditablesException extends GrupoOlympoException
{
    public function __construct()
    {
        parent::__construct('La gracia solo se puede modificar mientras el paquete esté pendiente.');
    }
}
