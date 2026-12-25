<?php

declare(strict_types=1);

namespace App\WhatsApp;

use Illuminate\Support\Str;

/**
 * Modo de prueba: hace todo el recorrido pero no manda nada.
 */
final class CanalSimulado implements CanalWhatsApp
{
    public function enviar(string $telefono, string $mensaje): string
    {
        return 'simulado-'.Str::uuid()->toString();
    }

    public function esSimulado(): bool
    {
        return true;
    }
}
