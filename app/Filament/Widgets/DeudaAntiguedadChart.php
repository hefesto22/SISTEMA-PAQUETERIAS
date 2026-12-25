<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Services\IndicadoresPaqueteria;
use Filament\Widgets\ChartWidget;

/**
 * "Deuda por antigüedad": saldo pendiente actual según días de atraso.
 */
class DeudaAntiguedadChart extends ChartWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '260px';

    /** Verde (al día) → rojo (más de 60 días). */
    private const COLORES = ['#10b981', '#f59e0b', '#fb923c', '#f97316', '#ef4444', '#b91c1c'];

    public function getHeading(): string
    {
        return 'Deuda por antigüedad';
    }

    public function getDescription(): string
    {
        return 'Saldo pendiente actual según días de atraso.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $tramos = $this->indicadores()->deudaPorAntiguedad();

        return [
            'labels'   => array_values(IndicadoresPaqueteria::TRAMOS_ANTIGUEDAD),
            'datasets' => [
                [
                    'label'           => 'Deuda (L)',
                    'data'            => array_values($tramos),
                    'backgroundColor' => self::COLORES,
                    'borderRadius'    => 4,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => ['beginAtZero' => true],
            ],
        ];
    }
}
