<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Paquete;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Permisos de Shield (ViewAny:Paquete, …) + visibilidad por vendedor:
 * un vendedor solo puede ver y editar sus paquetes.
 * El super_admin pasa siempre (Shield intercepta el Gate antes).
 */
class PaquetePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Paquete');
    }

    public function view(User $user, Paquete $paquete): bool
    {
        return $user->can('View:Paquete') && $paquete->esVisiblePara($user);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Paquete');
    }

    public function update(User $user, Paquete $paquete): bool
    {
        return $user->can('Update:Paquete') && $paquete->esVisiblePara($user);
    }

    public function delete(User $user, Paquete $paquete): bool
    {
        return $user->can('Delete:Paquete') && $paquete->esVisiblePara($user);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('Delete:Paquete');
    }

    public function restore(User $user, Paquete $paquete): bool
    {
        return $user->can('Restore:Paquete');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('RestoreAny:Paquete');
    }

    public function forceDelete(User $user, Paquete $paquete): bool
    {
        return $user->can('ForceDelete:Paquete');
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->can('ForceDeleteAny:Paquete');
    }
}
