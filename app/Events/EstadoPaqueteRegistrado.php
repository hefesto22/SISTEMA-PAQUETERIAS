<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Paquete;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un paquete se creó o cambió de estado. Sale cuando la transacción
 * termina bien: si se revierte, no se avisa nada.
 */
final class EstadoPaqueteRegistrado implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Paquete $paquete,
        public readonly bool $recienCreado,
    ) {}
}
