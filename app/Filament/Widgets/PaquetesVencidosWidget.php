<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Support\Formato;
use Filament\Widgets\Widget;

/**
 * Franja roja de Inicio: cuántos paquetes vencieron en el periodo y siguen
 * sin pagarse ("Requieren atención"), con enlace a la lista de vencidos.
 */
class PaquetesVencidosWidget extends Widget
{
    use UsaIndicadores;

    /** @var view-string */
    protected string $view = 'filament.widgets.paquetes-vencidos';

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $vencidos = $this->indicadores()->inicio()['vencidos'];

        return [
            'cantidad' => Formato::entero($vencidos['cantidad']),
            'monto'    => Formato::lempiras($vencidos['monto']),
            'url'      => PaqueteResource::getUrl('index', ['tab' => 'vencidos']),
        ];
    }
}
