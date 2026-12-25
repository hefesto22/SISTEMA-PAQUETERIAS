<?php

declare(strict_types=1);
use App\Domain\ValueObjects\Monto;
use App\Models\User;
use Database\Seeders\PermisosRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pest\Expectation;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
| Asigna a qué TestCase apunta cada carpeta. Feature usa el TestCase
| que corre con RefreshDatabase + Laravel app boot. Unit usa el base
| (sin DB) — más rápido, ideal para Value Objects y lógica pura.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Feature/Filament');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
| Custom expectations específicas del dominio Olympo.
*/

expect()->extend('toBeMonto', function (float $valor, string $moneda = 'HNL'): Expectation {
    /** @var Monto $monto */
    $monto = $this->value;

    expect($monto)->toBeInstanceOf(Monto::class);
    expect($monto->valor)->toBe($valor);
    expect($monto->moneda)->toBe($moneda);

    return $this;
});

expect()->extend('toBeValidRTN', function (): Expectation {
    expect((string) $this->value)->toMatch('/^\d{14}$/');

    return $this;
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

function actingAsAdmin(): User
{
    /** @var User $user */
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    test()->actingAs($user);

    return $user;
}

/**
 * Roles admin y vendedor con sus permisos (los mismos del seeder).
 */
function asegurarRolesDelNegocio(): void
{
    if (! Role::query()->where('name', User::ROL_VENDEDOR)->exists()) {
        test()->seed(PermisosRolesSeeder::class);
    }
}

function crearVendedora(string $nombre = 'Vendedora'): User
{
    asegurarRolesDelNegocio();

    /** @var User $usuario */
    $usuario = User::factory()->create(['name' => $nombre]);
    $usuario->assignRole(User::ROL_VENDEDOR);

    return $usuario;
}

function crearAdministrador(): User
{
    asegurarRolesDelNegocio();

    /** @var User $usuario */
    $usuario = User::factory()->create(['name' => 'Administración']);
    $usuario->assignRole(User::ROL_ADMIN);

    return $usuario;
}
