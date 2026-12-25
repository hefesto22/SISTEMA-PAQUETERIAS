<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClienteTelefono;
use App\Models\User;
use App\Models\WhatsappNumero;
use App\WhatsApp\CanalWhatsApp;

/**
 * Conecta y desconecta el número de WhatsApp de cada usuario.
 */
final class NumerosWhatsApp
{
    public function __construct(private readonly CanalWhatsApp $canal) {}

    /**
     * Hoy solo registra el número. Con la cuenta de Meta lista, este paso
     * será la ventana donde el dueño autoriza la conexión.
     */
    public function conectar(User $usuario, string $telefono): WhatsappNumero
    {
        return WhatsappNumero::query()->updateOrCreate(
            ['user_id' => $usuario->id],
            [
                'telefono'        => ClienteTelefono::normalizar($telefono),
                'simulado'        => $this->canal->esSimulado(),
                'conectado_at'    => now(),
                'desconectado_at' => null,
            ],
        );
    }

    public function desconectar(User $usuario): void
    {
        $this->conectadoDe($usuario->id)?->update(['desconectado_at' => now()]);
    }

    /**
     * Otra persona ya tiene conectado ese número.
     */
    public function estaOcupado(string $telefono, User $usuario): bool
    {
        return WhatsappNumero::query()
            ->conectados()
            ->where('telefono', ClienteTelefono::normalizar($telefono))
            ->where('user_id', '<>', $usuario->id)
            ->exists();
    }

    public function conectadoDe(?int $usuarioId): ?WhatsappNumero
    {
        return $usuarioId === null
            ? null
            : WhatsappNumero::query()->conectados()->where('user_id', $usuarioId)->first();
    }
}
