<?php

declare(strict_types=1);

use App\Enums\Periodo;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    // Martes 15 de diciembre de 2026
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @param array{0: CarbonImmutable|null, 1: CarbonImmutable|null} $rango
 *
 * @return array{0: string|null, 1: string|null}
 */
function comoTexto(array $rango): array
{
    return [$rango[0]?->format('Y-m-d H:i:s'), $rango[1]?->format('Y-m-d H:i:s')];
}

test('cada periodo da su rango de fechas', function (Periodo $periodo, ?string $desde, ?string $hasta): void {
    expect(comoTexto($periodo->rango()))->toBe([$desde, $hasta]);
})->with([
    'hoy'             => [Periodo::Hoy, '2026-12-15 00:00:00', '2026-12-15 23:59:59'],
    'ayer'            => [Periodo::Ayer, '2026-12-14 00:00:00', '2026-12-14 23:59:59'],
    'esta semana'     => [Periodo::EstaSemana, '2026-12-14 00:00:00', '2026-12-20 23:59:59'],
    'semana pasada'   => [Periodo::SemanaPasada, '2026-12-07 00:00:00', '2026-12-13 23:59:59'],
    'este mes'        => [Periodo::EsteMes, '2026-12-01 00:00:00', '2026-12-31 23:59:59'],
    'mes pasado'      => [Periodo::MesPasado, '2026-11-01 00:00:00', '2026-11-30 23:59:59'],
    'últimos 2 meses' => [Periodo::UltimosDosMeses, '2026-10-15 00:00:00', '2026-12-15 23:59:59'],
    'todo'            => [Periodo::Todo, null, null],
]);

test('el personalizado usa las fechas recibidas y las ordena si vienen al revés', function (): void {
    expect(comoTexto(Periodo::Personalizado->rango('2026-12-01', '2026-12-10')))
        ->toBe(['2026-12-01 00:00:00', '2026-12-10 23:59:59'])
        ->and(comoTexto(Periodo::Personalizado->rango('2026-12-10', '2026-12-01')))
        ->toBe(['2026-12-01 00:00:00', '2026-12-10 23:59:59'])
        ->and(comoTexto(Periodo::Personalizado->rango(null, '')))
        ->toBe([null, null]);
});

test('describe el periodo en español', function (): void {
    [$desde, $hasta] = Periodo::EsteMes->rango();

    expect(Periodo::describir($desde, $hasta))->toBe('Del 1 al 31 de diciembre de 2026')
        ->and(Periodo::describir(...Periodo::Hoy->rango()))->toBe('15 de diciembre de 2026')
        ->and(Periodo::describir(null, null))->toBe('Todo el historial');
});

test('el periodo por defecto es este mes', function (): void {
    expect(Periodo::predeterminado())->toBe(Periodo::EsteMes)
        ->and(Periodo::opciones())->toHaveCount(9);
});
