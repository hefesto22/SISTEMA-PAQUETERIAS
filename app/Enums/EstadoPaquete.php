<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Estados de un paquete.
 *
 * Igual que en el sistema de referencia, un paquete puede pasar de cualquier
 * estado a cualquier otro (para corregir errores sin trámites), con una sola
 * excepción: un paquete despachado ya se entregó y se cobró, así que solo el
 * superadministrador puede darlo por abandonado.
 *
 * "Cobrado" no es un estado aparte: lo está todo paquete pagado o despachado
 * (pasar de Pendiente a Despachado lo deja cobrado). "Vencido" tampoco: es un
 * aviso para los pendientes cuyo plazo ya pasó (Paquete::estaVencido()).
 */
enum EstadoPaquete: string implements HasColor, HasDescription, HasIcon, HasLabel
{
    case Pendiente = 'pendiente';
    case Pagado = 'pagado';
    case Despachado = 'despachado';
    case Abandonado = 'abandonado';

    public const MOTIVO_SOLO_SUPERADMIN = 'No permitido para tu rol';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente  => 'Pendiente',
            self::Pagado     => 'Pagado',
            self::Despachado => 'Despachado',
            self::Abandonado => 'Abandonado',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Pendiente  => 'Esperando el pago del cliente',
            self::Pagado     => 'El cliente ya pagó',
            self::Despachado => 'Entregado o enviado (queda cobrado)',
            self::Abandonado => 'Nadie lo reclamó',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente  => 'warning',
            self::Pagado     => 'success',
            self::Despachado => 'info',
            self::Abandonado => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Pendiente  => Heroicon::OutlinedClock,
            self::Pagado     => Heroicon::OutlinedCheckCircle,
            self::Despachado => Heroicon::OutlinedTruck,
            self::Abandonado => Heroicon::OutlinedNoSymbol,
        };
    }

    /**
     * Pagado o despachado: el dinero ya entró.
     */
    public function cuentaComoCobrado(): bool
    {
        return $this === self::Pagado || $this === self::Despachado;
    }

    /**
     * El paso que sigue en el camino normal: cobrar y después entregar.
     */
    public function siguiente(): ?self
    {
        return match ($this) {
            self::Pendiente                    => self::Pagado,
            self::Pagado                       => self::Despachado,
            self::Despachado, self::Abandonado => null,
        };
    }

    /**
     * Lo que se hace para llegar a este estado, para el botón de la lista.
     */
    public function verbo(): string
    {
        return match ($this) {
            self::Pendiente  => 'Devolver a pendiente',
            self::Pagado     => 'Registrar pago',
            self::Despachado => 'Despachar',
            self::Abandonado => 'Abandonar',
        };
    }

    /**
     * Los demás estados, en el orden en que se muestran.
     *
     * @return list<self>
     */
    public function otrosEstados(): array
    {
        return array_values(array_filter(self::cases(), fn (self $estado): bool => $estado !== $this));
    }

    public function puedeCambiarA(self $nuevo, bool $esSuperAdmin = false): bool
    {
        return $this->motivoNoPermitido($nuevo, $esSuperAdmin) === null && $nuevo !== $this;
    }

    /**
     * Por qué no se permite el cambio (null si se permite).
     */
    public function motivoNoPermitido(self $nuevo, bool $esSuperAdmin = false): ?string
    {
        if ($this === self::Despachado && $nuevo === self::Abandonado && ! $esSuperAdmin) {
            return self::MOTIVO_SOLO_SUPERADMIN;
        }

        return null;
    }

    /**
     * Opciones para selects: valor => etiqueta.
     *
     * @param list<self>|null $estados
     *
     * @return array<string, string>
     */
    public static function opciones(?array $estados = null): array
    {
        $opciones = [];

        foreach ($estados ?? self::cases() as $estado) {
            $opciones[$estado->value] = $estado->getLabel();
        }

        return $opciones;
    }
}
