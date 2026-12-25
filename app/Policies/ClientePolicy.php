<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Permisos de Shield (ViewAny:Cliente, …) + visibilidad por vendedor:
 * un vendedor solo puede ver y editar los clientes que tiene asignados.
 * El super_admin pasa siempre (Shield intercepta el Gate antes).
 */
class ClientePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Cliente');
    }

    public function view(User $user, Cliente $cliente): bool
    {
        return $user->can('View:Cliente') && $cliente->esVisiblePara($user);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Cliente');
    }

    public function update(User $user, Cliente $cliente): bool
    {
        return $user->can('Update:Cliente') && $cliente->esVisiblePara($user);
    }

    public function delete(User $user, Cliente $cliente): bool
    {
        return $user->can('Delete:Cliente') && $cliente->esVisiblePara($user);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('Delete:Cliente');
    }

    public function restore(User $user, Cliente $cliente): bool
    {
        return $user->can('Restore:Cliente');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('RestoreAny:Cliente');
    }

    public function forceDelete(User $user, Cliente $cliente): bool
    {
        return $user->can('ForceDelete:Cliente');
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->can('ForceDeleteAny:Cliente');
    }
}
