<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;
use Throwable;

/**
 * Periodos del filtro de Escritorio y Métricas (los mismos del sistema
 * de referencia). La semana empieza el lunes.
 */
enum Periodo: string implements HasLabel
{
    case Hoy = 'hoy';
    case Ayer = 'ayer';
    case EstaSemana = 'semana';
    case SemanaPasada = 'semana_pasada';
    case EsteMes = 'mes';
    case MesPasado = 'mes_pasado';
    case UltimosDosMeses = 'ultimos_2_meses';
    case Personalizado = 'personalizado';
    case Todo = 'todo';

    private const MESES = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    public static function predeterminado(): self
    {
        return self::EsteMes;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Hoy             => 'Hoy',
            self::Ayer            => 'Ayer',
            self::EstaSemana      => 'Esta semana',
            self::SemanaPasada    => 'Semana pasada',
            self::EsteMes         => 'Este mes',
            self::MesPasado       => 'Mes pasado',
            self::UltimosDosMeses => 'Últimos 2 meses',
            self::Personalizado   => 'Personalizado',
            self::Todo            => 'Todo',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $periodo) {
            $opciones[$periodo->value] = $periodo->getLabel();
        }

        return $opciones;
    }

    /**
     * Inicio y fin del periodo (null = sin límite por ese lado).
     * Solo "Personalizado" usa las fechas recibidas.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    public function rango(mixed $desde = null, mixed $hasta = null): array
    {
        $hoy = CarbonImmutable::today();

        return match ($this) {
            self::Hoy             => [$hoy, $hoy->endOfDay()],
            self::Ayer            => [$hoy->subDay(), $hoy->subDay()->endOfDay()],
            self::EstaSemana      => [$hoy->startOfWeek(CarbonInterface::MONDAY), $hoy->endOfWeek(CarbonInterface::SUNDAY)],
            self::SemanaPasada    => [$hoy->subWeek()->startOfWeek(CarbonInterface::MONDAY), $hoy->subWeek()->endOfWeek(CarbonInterface::SUNDAY)],
            self::EsteMes         => [$hoy->startOfMonth(), $hoy->endOfMonth()],
            self::MesPasado       => [$hoy->subMonthNoOverflow()->startOfMonth(), $hoy->subMonthNoOverflow()->endOfMonth()],
            self::UltimosDosMeses => [$hoy->subMonthsNoOverflow(2), $hoy->endOfDay()],
            self::Personalizado   => self::rangoPersonalizado($desde, $hasta),
            self::Todo            => [null, null],
        };
    }

    /**
     * Texto para el subtítulo: "Del 1 al 31 de diciembre de 2026".
     */
    public static function describir(?CarbonImmutable $desde, ?CarbonImmutable $hasta): string
    {
        if ($desde === null && $hasta === null) {
            return 'Todo el historial';
        }

        if ($desde === null) {
            return 'Hasta el '.self::fecha($hasta);
        }

        if ($hasta === null) {
            return 'Desde el '.self::fecha($desde);
        }

        if ($desde->isSameDay($hasta)) {
            return self::fecha($desde);
        }

        if ($desde->isSameMonth($hasta)) {
            return "Del {$desde->day} al ".self::fecha($hasta);
        }

        return 'Del '.self::fecha($desde).' al '.self::fecha($hasta);
    }

    private static function fecha(?CarbonImmutable $fecha): string
    {
        if ($fecha === null) {
            return '';
        }

        return "{$fecha->day} de ".self::MESES[$fecha->month - 1]." de {$fecha->year}";
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private static function rangoPersonalizado(mixed $desde, mixed $hasta): array
    {
        $inicio = self::aFecha($desde)?->startOfDay();
        $fin = self::aFecha($hasta)?->endOfDay();

        if ($inicio !== null && $fin !== null && $inicio->greaterThan($fin)) {
            return [$fin->startOfDay(), $inicio->endOfDay()];
        }

        return [$inicio, $fin];
    }

    private static function aFecha(mixed $valor): ?CarbonImmutable
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($valor);
        } catch (Throwable) {
            return null;
        }
    }
}
