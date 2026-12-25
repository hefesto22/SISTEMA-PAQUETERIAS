<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WhatsappEnvio;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los envíos los crea el sistema: en el panel solo se consultan.
 * Una vendedora ve los mensajes de sus paquetes.
 */
class WhatsappEnvioPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:WhatsappEnvio');
    }

    public function view(User $user, WhatsappEnvio $envio): bool
    {
        return $user->can('View:WhatsappEnvio') && $envio->esVisiblePara($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WhatsappEnvio $envio): bool
    {
        return false;
    }

    public function delete(User $user, WhatsappEnvio $envio): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
