<?php

declare(strict_types=1);

namespace App\WhatsApp;

/**
 * Un mensaje listo para entregarse al canal.
 */
final readonly class MensajeSaliente
{
    /**
     * @param string $telefono Con código de país y solo dígitos: 50494872194
     * @param string|null $desde Número del vendedor, o null para el general
     * @param array<string, string> $parametros Variable => valor, para los canales que usan plantillas
     */
    public function __construct(
        public string $telefono,
        public string $texto,
        public string $plantilla,
        public ?string $desde = null,
        public array $parametros = [],
    ) {}
}
