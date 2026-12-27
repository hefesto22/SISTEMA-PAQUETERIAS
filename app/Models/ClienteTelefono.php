<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClienteTelefono extends Model
{
    protected $table = 'cliente_telefonos';

    /** @var list<string> */
    protected $fillable = [
        'cliente_id',
        'numero',
        'es_principal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ClienteTelefono $telefono): void {
            $telefono->numero = self::normalizar((string) $telefono->numero);
        });

        // Solo un teléfono principal por cliente
        static::saved(function (ClienteTelefono $telefono): void {
            if (! $telefono->es_principal) {
                return;
            }

            static::query()
                ->where('cliente_id', $telefono->cliente_id)
                ->whereKeyNot($telefono->getKey())
                ->update(['es_principal' => false]);
        });
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Deja solo los dígitos y quita el código de país 504.
     * "+504 9487-2194" → "94872194".
     */
    public static function normalizar(string $numero): string
    {
        $digitos = preg_replace('/\D+/', '', $numero) ?? '';

        if (strlen($digitos) > 8 && str_starts_with($digitos, '504')) {
            $digitos = substr($digitos, 3);
        }

        return $digitos;
    }

    /**
     * "94872194" → "+504 9487-2194".
     */
    public static function formatear(?string $numero): string
    {
        $digitos = self::normalizar((string) $numero);

        if (strlen($digitos) !== 8) {
            return $digitos;
        }

        return '+504 '.substr($digitos, 0, 4).'-'.substr($digitos, 4);
    }

    /**
     * Como lo pide WhatsApp: "94872194" → "50494872194". Un número de otro
     * país ya trae su código y se deja igual.
     */
    public static function internacional(?string $numero): string
    {
        $digitos = self::normalizar((string) $numero);

        return strlen($digitos) === 8 ? '504'.$digitos : $digitos;
    }

    /**
     * "3301-2826, 94872194" → ["50433012826", "50494872194"].
     *
     * @return list<string>
     */
    public static function listaInternacional(string $numeros): array
    {
        return array_values(array_filter(array_map(self::internacional(...), explode(',', $numeros))));
    }

    /**
     * Ocho dígitos de Honduras, o de 10 a 15 con código de país.
     */
    public static function sirveParaWhatsApp(?string $numero): bool
    {
        $largo = strlen(self::normalizar((string) $numero));

        return $largo === 8 || ($largo >= 10 && $largo <= 15);
    }
}
