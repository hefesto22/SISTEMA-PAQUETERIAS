<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * En qué va la revisión de una plantilla en Meta (los valores son los de su API).
 */
enum EstadoPlantillaMeta: string implements HasColor, HasLabel
{
    case Pendiente = 'PENDING';
    case Aprobada = 'APPROVED';
    case Rechazada = 'REJECTED';
    case Pausada = 'PAUSED';
    case Desactivada = 'DISABLED';

    /**
     * Meta tiene más estados y agrega otros; uno que no conocemos no sirve
     * para enviar, igual que uno pendiente.
     */
    public static function desdeMeta(mixed $valor): self
    {
        return (is_string($valor) ? self::tryFrom($valor) : null) ?? self::Pendiente;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente   => 'En revisión',
            self::Aprobada    => 'Aprobada',
            self::Rechazada   => 'Rechazada',
            self::Pausada     => 'Pausada',
            self::Desactivada => 'Desactivada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente => 'warning',
            self::Aprobada  => 'success',
            default         => 'danger',
        };
    }

    /**
     * Meta solo deja corregir una plantilla ya revisada.
     */
    public function sePuedeEditar(): bool
    {
        return in_array($this, [self::Aprobada, self::Rechazada, self::Pausada], true);
    }
}
