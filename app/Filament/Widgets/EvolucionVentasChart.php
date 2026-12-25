<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Services\IndicadoresPaqueteria;
use Filament\Widgets\ChartWidget;

/**
 * "Evolución del período": monto vendido (paquetes creados) contra monto
 * cobrado (pagos registrados), con granularidad Auto/Día/Semana/Mes.
 */
class EvolucionVentasChart extends ChartWidget
{
    use UsaIndicadores;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '320px';

    public ?string $filter = 'auto';

    /** @var array{etiquetas: list<string>, vendido: list<float>, cobrado: list<float>, unidad: 'day'|'week'|'month'}|null */
    private ?array $serie = null;

    public function getHeading(): string
    {
        return 'Evolución del período';
    }

    public function getDescription(): string
    {
        $unidad = match ($this->serie()['unidad']) {
            'week'  => 'semana',
            'month' => 'mes',
            default => 'día',
        };

        return 'Monto vendido (paquetes creados) vs monto cobrado (pagos registrados). Granularidad: '
            .$unidad.($this->filter === 'auto' || $this->filter === null ? ' (automática)' : '');
    }

    /**
     * @return array<string, string>
     */
    protected function getFilters(): array
    {
        return IndicadoresPaqueteria::GRANULARIDADES;
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $serie = $this->serie();

        return [
            'labels'   => $serie['etiquetas'],
            'datasets' => [
                [
                    'label'           => 'Vendido',
                    'data'            => $serie['vendido'],
                    'borderColor'     => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.12)',
                    'fill'            => true,
                    'tension'         => 0.4,
                    'pointRadius'     => 0,
                ],
                [
                    'label'           => 'Cobrado',
                    'data'            => $serie['cobrado'],
                    'borderColor'     => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.12)',
                    'fill'            => true,
                    'tension'         => 0.4,
                    'pointRadius'     => 0,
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
                'legend' => ['display' => true, 'position' => 'bottom'],
            ],
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'scales'      => [
                'y' => ['beginAtZero' => true],
            ],
        ];
    }

    /**
     * @return array{etiquetas: list<string>, vendido: list<float>, cobrado: list<float>, unidad: 'day'|'week'|'month'}
     */
    private function serie(): array
    {
        return $this->serie ??= $this->indicadores()->evolucion($this->filter ?? 'auto');
    }
}
