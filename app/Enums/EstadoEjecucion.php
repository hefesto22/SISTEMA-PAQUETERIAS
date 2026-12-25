<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EstadoEjecucion: string implements HasLabel
{
    case EnCurso = 'en_curso';
    case Completada = 'completada';
    case Fallida = 'fallida';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnCurso    => 'En curso',
            self::Completada => 'Completada',
            self::Fallida    => 'Con error',
        };
    }
}
