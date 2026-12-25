<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EstadoPaquete;
use App\Models\Cliente;
use App\Models\Paquete;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Los estados avanzan con Paquete::cambiarEstado(), igual que en el panel,
 * para que el historial quede completo. Las fechas se ajustan después
 * para que un paquete de hace un mes no aparezca pagado hoy.
 *
 * @extends Factory<Paquete>
 */
class PaqueteFactory extends Factory
{
    protected $model = Paquete::class;

    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cliente_id'       => Cliente::factory(),
            'descripcion'      => null,
            'precio'           => fake()->numberBetween(6, 70) * 50,
            'cantidad_prendas' => fake()->numberBetween(1, 12),
            'dias_gracia'      => 0,
        ];
    }

    public function configure(): static
    {
        // El movimiento inicial lleva la misma fecha que el paquete
        return $this->afterCreating(function (Paquete $paquete): void {
            $paquete->movimientos()->reorder()->oldest('id')->first()?->forceFill([
                'created_at' => $paquete->created_at,
            ])->saveQuietly();
        });
    }

    /**
     * Creado hace N días, a una hora de trabajo (8:00–19:59), nunca en el futuro.
     */
    public function creadoHace(int $dias): static
    {
        return $this->state(function (array $attributes) use ($dias): array {
            $ahora = CarbonImmutable::now();
            $creado = $ahora->subDays($dias)->setTime(fake()->numberBetween(8, 19), fake()->numberBetween(0, 59));

            if ($creado->greaterThan($ahora)) {
                $creado = $ahora->subMinutes(fake()->numberBetween(1, 90));
            }

            return [
                'created_at'  => $creado,
                'updated_at'  => $creado,
                'descripcion' => $creado->day.' '.self::MESES[$creado->month - 1],
            ];
        });
    }

    public function conGracia(int $dias): static
    {
        return $this->state(fn (array $attributes): array => [
            'dias_gracia' => $dias,
        ]);
    }

    public function pagado(): static
    {
        return $this->afterCreating(fn (Paquete $paquete) => $this->avanzar($paquete, [EstadoPaquete::Pagado]));
    }

    public function despachado(): static
    {
        return $this->afterCreating(fn (Paquete $paquete) => $this->avanzar($paquete, [EstadoPaquete::Pagado, EstadoPaquete::Despachado]));
    }

    public function abandonado(): static
    {
        return $this->afterCreating(fn (Paquete $paquete) => $this->avanzar($paquete, [EstadoPaquete::Abandonado]));
    }

    /**
     * Pendiente y vencido hace N días (sin días de gracia).
     */
    public function vencido(int $diasVencido = 5): static
    {
        return $this->conGracia(0)->creadoHace(Paquete::diasBaseVencimiento() + $diasVencido);
    }

    /**
     * @param list<EstadoPaquete> $estados
     */
    private function avanzar(Paquete $paquete, array $estados): void
    {
        $ahora = CarbonImmutable::now();
        $momento = CarbonImmutable::parse($paquete->created_at);

        foreach ($estados as $estado) {
            $paquete->cambiarEstado($estado);

            // Normalmente se resuelve en los primeros días (hasta 10)
            $momento = $momento->addHours(fake()->numberBetween(2, 24 * 10));

            // Un paquete se da por abandonado después de vencer
            if ($estado === EstadoPaquete::Abandonado) {
                $momento = CarbonImmutable::parse($paquete->vence_at)->addDays(fake()->numberBetween(1, 10))->setTime(10, 0);
            }

            if ($momento->greaterThan($ahora)) {
                $momento = $ahora;
            }

            $columna = match ($estado) {
                EstadoPaquete::Pagado     => 'pagado_at',
                EstadoPaquete::Despachado => 'despachado_at',
                EstadoPaquete::Abandonado => 'abandonado_at',
                EstadoPaquete::Pendiente  => null,
            };

            if ($columna !== null) {
                $paquete->forceFill([$columna => $momento])->saveQuietly();
            }

            $paquete->movimientos()->reorder()->latest('id')->first()?->forceFill([
                'created_at' => $momento,
            ])->saveQuietly();
        }
    }
}
