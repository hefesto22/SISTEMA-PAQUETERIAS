<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\HtmlString;

/**
 * Formatos de presentación usados en pantallas y widgets
 * (los mismos del sistema de referencia: "L 1,100.00", "31 dic").
 */
final class Formato
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const MESES_LARGOS = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    /**
     * 118925.5 → "L 118,925.50".
     */
    public static function lempiras(float|int|string|null $monto): string
    {
        return 'L '.number_format((float) $monto, 2);
    }

    /**
     * 1900000 → "L 1.9M", 40250 → "L 40k" (para leyendas y ejes).
     */
    public static function lempirasCorto(float|int|string|null $monto): string
    {
        $valor = (float) $monto;

        return match (true) {
            $valor >= 1_000_000 => 'L '.rtrim(rtrim(number_format($valor / 1_000_000, 1), '0'), '.').'M',
            $valor >= 1_000     => 'L '.number_format($valor / 1_000, 0).'k',
            default             => 'L '.number_format($valor, 0),
        };
    }

    /**
     * 0.1265 → "12.7%" (recibe la fracción, no el porcentaje).
     */
    public static function porcentaje(float $fraccion, int $decimales = 1): string
    {
        return number_format($fraccion * 100, $decimales).'%';
    }

    public static function entero(int|float $valor): string
    {
        return number_format((float) $valor, 0);
    }

    /**
     * "31 dic".
     */
    public static function fechaCorta(?CarbonInterface $fecha): string
    {
        return $fecha !== null ? $fecha->day.' '.self::MESES[$fecha->month - 1] : '—';
    }

    /**
     * "31 dic", o "31 dic 2025" si no es de este año.
     */
    public static function fecha(?CarbonInterface $fecha): string
    {
        return self::fechaCorta($fecha).($fecha !== null && ! $fecha->isCurrentYear() ? ' '.$fecha->year : '');
    }

    /**
     * "12:23 p. m.".
     */
    public static function hora(?CarbonInterface $fecha): ?string
    {
        return $fecha !== null ? $fecha->format('g:i').($fecha->hour < 12 ? ' a. m.' : ' p. m.') : null;
    }

    /**
     * "24 de diciembre de 2026".
     */
    public static function fechaLarga(?CarbonInterface $fecha): string
    {
        return $fecha !== null
            ? $fecha->day.' de '.self::MESES_LARGOS[$fecha->month - 1].' de '.$fecha->year
            : '—';
    }

    /**
     * Texto de varias líneas para mostrarlo tal cual, con sus saltos.
     */
    public static function parrafos(string $texto): HtmlString
    {
        return new HtmlString(nl2br(e($texto)));
    }

    /**
     * 1 → "1 paquete", 3 → "3 paquetes".
     */
    public static function cantidad(int $cantidad, string $singular, string $plural): string
    {
        return self::entero($cantidad).' '.($cantidad === 1 ? $singular : $plural);
    }
}
