<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Concerns;

use App\Enums\Periodo;
use App\Filament\Resources\Paquetes\PaqueteResource;
use App\Models\User;
use App\Services\IndicadoresPaqueteria;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\Auth;

/**
 * Los widgets leen el periodo y el vendedor del filtro de la página
 * y se recalculan cuando cambian.
 */
trait UsaIndicadores
{
    use InteractsWithPageFilters;

    protected function indicadores(): IndicadoresPaqueteria
    {
        return IndicadoresPaqueteria::desdeFiltros($this->usuarioActual(), $this->pageFilters, $this->periodoPredeterminado());
    }

    /**
     * La lista de paquetes con el mismo periodo y vendedor que cuenta el widget.
     *
     * @param bool $porVencimiento El widget cuenta por fecha de vencimiento y no de creación
     */
    protected function urlDePaquetes(string $pestana, bool $porVencimiento = false): string
    {
        $indicadores = $this->indicadores();

        return PaqueteResource::urlDePestana($pestana, $indicadores->desde, $indicadores->hasta, $indicadores->vendedorId, $porVencimiento);
    }

    /**
     * Si la página todavía no mandó el periodo (no debería pasar), el de Inicio.
     */
    protected function periodoPredeterminado(): Periodo
    {
        return Periodo::EsteMes;
    }

    protected function usuarioActual(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
