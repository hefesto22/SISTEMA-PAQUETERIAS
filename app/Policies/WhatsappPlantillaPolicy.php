<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WhatsappPlantilla;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Las plantillas no se borran (los envíos y las reglas las usan): se desactivan.
 */
class WhatsappPlantillaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:WhatsappPlantilla');
    }

    public function view(User $user, WhatsappPlantilla $plantilla): bool
    {
        return $user->can('View:WhatsappPlantilla');
    }

    public function create(User $user): bool
    {
        return $user->can('Create:WhatsappPlantilla');
    }

    public function update(User $user, WhatsappPlantilla $plantilla): bool
    {
        return $user->can('Update:WhatsappPlantilla');
    }

    public function delete(User $user, WhatsappPlantilla $plantilla): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
