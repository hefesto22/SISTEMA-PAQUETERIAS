<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsaIndicadores;
use App\Models\User;
use App\Support\Formato;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * "Top vendedores": vendido y cobrado por vendedor en el periodo, con una
 * barra relativa al primero y sus abandonados. Solo lo ve administración.
 */
class RankingVendedoresWidget extends Widget
{
    use UsaIndicadores;

    /** @var view-string */
    protected string $view = 'filament.widgets.ranking-vendedores';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $usuario = Auth::user();

        return $usuario instanceof User && $usuario->esAdministrador();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $vendedores = [];

        foreach ($this->indicadores()->topVendedores() as $i => $fila) {
            $porcentaje = $fila['paquetes'] > 0 ? $fila['abandonados'] / $fila['paquetes'] : 0.0;

            $vendedores[] = [
                'posicion'    => $i + 1,
                'nombre'      => $fila['nombre'],
                'vendido'     => Formato::lempiras($fila['vendido']),
                'paquetes'    => Formato::cantidad($fila['paquetes'], 'paquete', 'paquetes'),
                'cobrado'     => Formato::lempiras($fila['cobrado']),
                'abandonados' => $fila['abandonados'] > 0
                    ? Formato::cantidad($fila['abandonados'], 'abandonado', 'abandonados').' ('.Formato::porcentaje($porcentaje, 0).')'
                    : null,
                'ancho'   => max(2, (int) round($fila['proporcion'] * 100)),
                'primero' => $i === 0,
            ];
        }

        return ['vendedores' => $vendedores];
    }
}
