<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * En qué va un mensaje de WhatsApp.
 */
enum EstadoEnvio: string implements HasColor, HasIcon, HasLabel
{
    case EnCola = 'en_cola';
    case Enviado = 'enviado';
    case Entregado = 'entregado';
    case Leido = 'leido';
    case Fallido = 'fallido';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnCola    => 'En cola',
            self::Enviado   => 'Enviado',
            self::Entregado => 'Entregado',
            self::Leido     => 'Leído',
            self::Fallido   => 'Fallido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EnCola                   => 'gray',
            self::Enviado, self::Entregado => 'success',
            self::Leido                    => 'info',
            self::Fallido                  => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::EnCola    => Heroicon::OutlinedClock,
            self::Enviado   => Heroicon::OutlinedCheck,
            self::Entregado => Heroicon::OutlinedCheckCircle,
            self::Leido     => Heroicon::OutlinedEye,
            self::Fallido   => Heroicon::OutlinedExclamationCircle,
        };
    }

    /**
     * Los estados de un mensaje que sí salió (uno entregado o leído también se envió).
     *
     * @return list<self>
     */
    public static function salieron(): array
    {
        return [self::Enviado, self::Entregado, self::Leido];
    }

    /**
     * WhatsApp avisa cada paso por separado y pueden llegar en desorden:
     * un "entregado" atrasado no debe borrar un "leído".
     */
    public function esAnteriorA(self $otro): bool
    {
        $orden = [self::EnCola, self::Enviado, self::Entregado, self::Leido];

        return array_search($this, $orden, true) < array_search($otro, $orden, true);
    }
}
