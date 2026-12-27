<?php

declare(strict_types=1);

namespace App\WhatsApp;

use App\Models\Cliente;
use App\Models\Paquete;
use App\Support\Formato;
use Carbon\CarbonImmutable;

/**
 * Las variables que se pueden usar en una plantilla: {{paquete.codigo}}.
 */
final class VariablesDePlantilla
{
    private const PATRON = '/\{\{\s*([a-z_.]+)\s*\}\}/i';

    /** Siempre vale lo mismo: no depende del paquete. */
    public const NEGOCIO = 'negocio.nombre';

    /** Variable => ejemplo de lo que se verá en el mensaje. */
    public const DISPONIBLES = [
        'cliente.nombre'             => 'María López',
        'paquete.codigo'             => 'PKG-000125',
        'paquete.precio'             => 'L 1,250.00',
        'paquete.prendas'            => '3 prendas',
        'paquete.fecha_vencimiento'  => '31 de diciembre de 2026',
        'paquete.estado_vencimiento' => 'vence en 3 días',
        'vendedor.nombre'            => 'Karla Rivera',
        'negocio.nombre'             => 'Nombre del negocio',
    ];

    public static function reemplazar(string $cuerpo, Paquete $paquete): string
    {
        return self::sustituir($cuerpo, self::valores($paquete));
    }

    /**
     * Las variables que dependen del paquete, con su valor.
     *
     * @return array<string, string>
     */
    public static function parametros(string $cuerpo, Paquete $paquete): array
    {
        return array_intersect_key(self::valores($paquete), array_flip(self::usadas($cuerpo)));
    }

    /**
     * Variables del texto que dependen del paquete, en el orden en que aparecen.
     *
     * @return list<key-of<self::DISPONIBLES>>
     */
    public static function usadas(string $cuerpo): array
    {
        preg_match_all(self::PATRON, $cuerpo, $coincidencias);

        $usadas = [];

        foreach (array_unique($coincidencias[1]) as $variable) {
            if ($variable !== self::NEGOCIO && array_key_exists($variable, self::DISPONIBLES)) {
                $usadas[] = $variable;
            }
        }

        return $usadas;
    }

    /**
     * Cambia cada variable conocida por lo que devuelva la función.
     *
     * @param callable(string): string $cambiar
     */
    public static function transformar(string $cuerpo, callable $cambiar): string
    {
        return (string) preg_replace_callback(
            self::PATRON,
            fn (array $coincidencia): string => array_key_exists($coincidencia[1], self::DISPONIBLES)
                ? $cambiar($coincidencia[1])
                : $coincidencia[0],
            $cuerpo,
        );
    }

    /**
     * El mensaje con datos inventados, para la vista previa.
     */
    public static function ejemplo(string $cuerpo): string
    {
        return self::sustituir($cuerpo, [
            ...self::DISPONIBLES,
            'negocio.nombre' => config()->string('app.name'),
        ]);
    }

    /**
     * Variables del texto que no existen: llegarían tal cual al cliente.
     *
     * @return list<string>
     */
    public static function desconocidas(string $cuerpo): array
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $cuerpo, $coincidencias);

        $usadas = array_map(trim(...), $coincidencias[1]);

        return array_values(array_unique(array_filter(
            $usadas,
            fn (string $variable): bool => ! array_key_exists($variable, self::DISPONIBLES),
        )));
    }

    /**
     * "vence en 3 días", "vence mañana", "vence hoy", "venció hace 5 días".
     */
    public static function estadoVencimiento(Paquete $paquete): string
    {
        $dias = (int) CarbonImmutable::today()->diffInDays(CarbonImmutable::parse($paquete->vence_at)->startOfDay());

        return match (true) {
            $dias === 0  => 'vence hoy',
            $dias === 1  => 'vence mañana',
            $dias === -1 => 'venció ayer',
            $dias > 0    => 'vence en '.Formato::cantidad($dias, 'día', 'días'),
            default      => 'venció hace '.Formato::cantidad(abs($dias), 'día', 'días'),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function valores(Paquete $paquete): array
    {
        /** @var Cliente|null $cliente */
        $cliente = $paquete->cliente()->withTrashed()->first();

        return [
            'cliente.nombre'             => trim((string) $cliente?->nombre),
            'paquete.codigo'             => (string) $paquete->codigo,
            'paquete.precio'             => Formato::lempiras($paquete->precio),
            'paquete.prendas'            => Formato::cantidad((int) $paquete->cantidad_prendas, 'prenda', 'prendas'),
            'paquete.fecha_vencimiento'  => Formato::fechaLarga($paquete->vence_at),
            'paquete.estado_vencimiento' => self::estadoVencimiento($paquete),
            'vendedor.nombre'            => (string) $paquete->vendedor?->name,
            'negocio.nombre'             => config()->string('app.name'),
        ];
    }

    /**
     * @param array<string, string> $valores
     */
    private static function sustituir(string $cuerpo, array $valores): string
    {
        return self::transformar($cuerpo, fn (string $variable): string => $valores[$variable]);
    }
}
