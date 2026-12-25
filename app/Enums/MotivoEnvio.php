<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Por qué se mandó un mensaje de WhatsApp.
 */
enum MotivoEnvio: string implements HasLabel
{
    /** Alguien tocó "Enviar recordatorio". */
    case Manual = 'manual';

    /** El paquete se creó o cambió de estado. */
    case Estado = 'estado';

    /** Recordatorio diario alrededor del vencimiento. */
    case Vencimiento = 'vencimiento';

    public function getLabel(): string
    {
        return $this->esAutomatico() ? 'Automático' : 'Manual';
    }

    public function esAutomatico(): bool
    {
        return $this !== self::Manual;
    }

    /**
     * Los que le recuerdan un pago pendiente (no los avisos de estado).
     *
     * @return list<self>
     */
    public static function recordatorios(): array
    {
        return [self::Manual, self::Vencimiento];
    }
}
