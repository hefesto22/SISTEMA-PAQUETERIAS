<?php

declare(strict_types=1);

namespace App\WhatsApp\Meta;

use App\WhatsApp\VariablesDePlantilla;

/**
 * Traduce nuestras plantillas al formato de Meta, que solo admite variables
 * con minúsculas y guion bajo: {{cliente.nombre}} → {{cliente_nombre}}.
 *
 * El nombre del negocio va escrito, no como variable: siempre es el mismo y
 * Meta rechaza las plantillas que empiezan o terminan con una variable.
 */
final class TextoMeta
{
    public static function cuerpo(string $cuerpo): string
    {
        return trim(VariablesDePlantilla::transformar(
            $cuerpo,
            fn (string $variable): string => $variable === VariablesDePlantilla::NEGOCIO
                ? config()->string('app.name')
                : '{{'.self::nombre($variable).'}}',
        ));
    }

    public static function nombre(string $variable): string
    {
        return str_replace('.', '_', $variable);
    }

    /**
     * Un valor no puede llevar saltos de línea, tabulaciones ni muchos
     * espacios seguidos, ni ir vacío.
     */
    public static function valor(string $valor): string
    {
        $limpio = trim((string) preg_replace('/\s+/u', ' ', $valor));

        return $limpio === '' ? '-' : $limpio;
    }

    /**
     * Por qué Meta rechazaría este texto, o null si no se ve problema.
     */
    public static function problema(string $cuerpo): ?string
    {
        $texto = self::cuerpo($cuerpo);

        return match (true) {
            str_starts_with($texto, '{{'), str_ends_with($texto, '}}') => 'Meta no acepta mensajes que empiezan o terminan con una variable: agrega texto antes o después.',
            mb_strlen($texto) > 1024                                   => 'El mensaje pasa de 1,024 caracteres.',
            default                                                    => null,
        };
    }
}
