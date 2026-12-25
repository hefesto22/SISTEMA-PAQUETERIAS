<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\EstadoPaquete;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Support\Formato;
use Filament\Widgets\ChartWidget;

/**
 * "Paquetes por estado": los paquetes creados en el periodo según su estado
 * actual, con cantidad y monto en la leyenda.
 */
class PaquetesPorEstadoChart extends ChartWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '260px';

    private const COLORES = [
        'pendiente'  => '#f59e0b',
        'pagado'     => '#10b981',
        'despachado' => '#0ea5e9',
        'abandonado' => '#6b7280',
    ];

    public function getHeading(): string
    {
        return 'Paquetes por estado';
    }

    public function getDescription(): string
    {
        return 'Paquetes creados en el período y su monto.';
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
        $porEstado = $this->indicadores()->paquetesPorEstado();

        $etiquetas = [];
        $cantidades = [];
        $colores = [];

        foreach ($porEstado as $valor => $totales) {
            $estado = EstadoPaquete::from($valor);
            $etiquetas[] = $estado->getLabel().' · '.Formato::cantidad($totales['cantidad'], 'paquete', 'paquetes').' · '.Formato::lempirasCorto($totales['monto']);
            $cantidades[] = $totales['cantidad'];
            $colores[] = self::COLORES[$valor] ?? '#6b7280';
        }

        return [
            'labels'   => $etiquetas,
            'datasets' => [
                [
                    'label'           => 'Paquetes',
                    'data'            => $cantidades,
                    'backgroundColor' => $colores,
                    'borderRadius'    => 4,
                ],
            ],
        ];
    }

    /**
     * Barras horizontales, como en el sistema de referencia.
     *
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins'   => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'x' => ['beginAtZero' => true],
            ],
        ];
    }
}
