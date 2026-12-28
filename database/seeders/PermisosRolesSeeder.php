<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de los roles del negocio. Corre después de AdminUserSeeder,
 * que es el que genera con Shield los permisos de cada Resource.
 *
 *  - admin:    todo, menos administrar roles y permisos.
 *  - vendedor: ver, crear y editar clientes y paquetes (solo los suyos:
 *              eso lo garantizan las policies y las consultas), y ver los
 *              mensajes de WhatsApp de esos paquetes.
 */
class PermisosRolesSeeder extends Seeder
{
    /** @var list<string> */
    public const PERMISOS_VENDEDOR = [
        'ViewAny:Cliente',
        'View:Cliente',
        'Create:Cliente',
        'Update:Cliente',
        'ViewAny:Paquete',
        'View:Paquete',
        'Create:Paquete',
        'Update:Paquete',
        'ViewAny:WhatsappEnvio',
        'View:WhatsappEnvio',
    ];

    /** Además de los anteriores; el resto los genera Shield. */
    private const PERMISOS_ADMIN = [
        'ViewAny:WhatsappPlantilla',
        'View:WhatsappPlantilla',
        'Create:WhatsappPlantilla',
        'Update:WhatsappPlantilla',
        'ViewAny:Activity',
        'View:Activity',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Por si Shield todavía no los generó (por ejemplo, en tests)
        foreach ([...self::PERMISOS_VENDEDOR, ...self::PERMISOS_ADMIN] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }

        $admin = Role::findOrCreate(User::ROL_ADMIN, 'web');
        $admin->syncPermissions(
            Permission::query()
                ->where('guard_name', 'web')
                ->where('name', 'not like', '%:Role')
                ->get()
        );

        $vendedor = Role::findOrCreate(User::ROL_VENDEDOR, 'web');
        $vendedor->syncPermissions(self::PERMISOS_VENDEDOR);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info('✓ Permisos asignados a los roles admin y vendedor.');
    }
}
