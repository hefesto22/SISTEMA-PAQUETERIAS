<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    protected $model = Cliente::class;

    private const NOMBRES = [
        'María', 'José', 'Ana', 'Carlos', 'Karla', 'Luis', 'Sofía', 'Jorge', 'Daniela', 'Óscar',
        'Gabriela', 'Fernando', 'Alejandra', 'Marvin', 'Wendy', 'Kevin', 'Iris', 'Elvin', 'Lesly', 'Josué',
        'Nidia', 'Allan', 'Yessenia', 'Edwin', 'Dunia', 'Mario', 'Belkis', 'Selvin', 'Glenda', 'Ricardo',
    ];

    private const APELLIDOS = [
        'Hernández', 'López', 'Martínez', 'Rodríguez', 'Mejía', 'Reyes', 'Flores', 'Castro', 'Paz', 'Rivera',
        'Pineda', 'Fúnez', 'Zelaya', 'Orellana', 'Bonilla', 'Maldonado', 'Cárcamo', 'Aguilar', 'Sorto', 'Mendoza',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre'      => fake()->randomElement(self::NOMBRES).' '.fake()->randomElement(self::APELLIDOS),
            'email'       => fake()->optional(0.3)->safeEmail(),
            'vendedor_id' => null,
            'notas'       => null,
        ];
    }

    public function deVendedor(User $vendedor): static
    {
        return $this->state(fn (array $attributes): array => [
            'vendedor_id' => $vendedor->id,
        ]);
    }

    /**
     * Con un teléfono principal (8 dígitos, sin el 504).
     */
    public function conTelefono(?string $numero = null): static
    {
        return $this->afterCreating(function (Cliente $cliente) use ($numero): void {
            $cliente->telefonos()->create([
                'numero'       => $numero ?? self::telefonoAleatorio(),
                'es_principal' => true,
            ]);
        });
    }

    /**
     * Con una dirección principal.
     */
    public function conDireccion(): static
    {
        return $this->afterCreating(function (Cliente $cliente): void {
            /** @var array<string, string> $departamentos */
            $departamentos = config()->array('honduras.localizacion.departamentos');
            $codigo = (string) fake()->randomElement(array_keys($departamentos));

            $cliente->direcciones()->create([
                'departamento' => $codigo,
                'ciudad'       => $departamentos[$codigo] ?? 'Santa Rosa de Copán',
                'direccion'    => fake()->randomElement(['Barrio El Centro', 'Colonia Las Flores', 'Barrio Mercedes', 'Colonia Santa Teresa', 'Aldea El Rosario']).', '.fake()->randomElement(['casa color blanco', 'frente a la iglesia', 'contiguo a la pulpería', 'media cuadra del parque']),
                'es_principal' => true,
            ]);
        });
    }

    public static function telefonoAleatorio(): string
    {
        return fake()->unique()->numerify(fake()->randomElement(['3', '8', '9']).'#######');
    }
}
