<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClienteDireccion extends Model
{
    protected $table = 'cliente_direcciones';

    /** @var list<string> */
    protected $fillable = [
        'cliente_id',
        'departamento',
        'ciudad',
        'direccion',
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
        // Solo una dirección principal por cliente
        static::saved(function (ClienteDireccion $direccion): void {
            if (! $direccion->es_principal) {
                return;
            }

            static::query()
                ->where('cliente_id', $direccion->cliente_id)
                ->whereKeyNot($direccion->getKey())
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

    public static function nombreDepartamento(?string $codigo): string
    {
        $departamentos = config()->array('honduras.localizacion.departamentos');

        return is_string($departamentos[$codigo] ?? null) ? $departamentos[$codigo] : (string) $codigo;
    }

    /**
     * "Barrio El Centro, Santa Rosa de Copán, Copán".
     */
    public function resumen(): string
    {
        $partes = [
            trim((string) $this->direccion),
            trim((string) $this->ciudad),
            self::nombreDepartamento($this->departamento),
        ];

        return implode(', ', array_filter($partes, fn (string $parte): bool => $parte !== ''));
    }
}
