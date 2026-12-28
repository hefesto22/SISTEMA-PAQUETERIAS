<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EstadoEnvio;
use App\Enums\EstadoPaquete;
use App\Enums\MotivoEnvio;
use App\Jobs\EnviarMensajeWhatsApp;
use App\Models\ClienteTelefono;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappEjecucion;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappPlantilla;
use App\Models\WhatsappReglaEstado;
use App\WhatsApp\CanalWhatsApp;
use Carbon\CarbonImmutable;

/**
 * Decide qué mensaje de WhatsApp toca y lo registra antes de mandarlo, para
 * que en Envíos quede todo: lo que salió y lo que falló.
 */
final class AvisosWhatsApp
{
    private static bool $enSilencio = false;

    public function __construct(
        private readonly CanalWhatsApp $canal,
        private readonly NumerosWhatsApp $numeros,
    ) {}

    /**
     * Ejecuta algo sin avisar a nadie: datos de muestra o importaciones, donde
     * crear miles de paquetes viejos no debe mandar miles de mensajes.
     *
     * @template T
     *
     * @param callable(): T $accion
     *
     * @return T
     */
    public static function enSilencio(callable $accion): mixed
    {
        $anterior = self::$enSilencio;
        self::$enSilencio = true;

        try {
            return $accion();
        } finally {
            self::$enSilencio = $anterior;
        }
    }

    public function esSimulado(): bool
    {
        return $this->canal->esSimulado();
    }

    /**
     * La plantilla del botón "Enviar recordatorio" (la misma del aviso de vencimiento).
     */
    public function plantillaRecordatorio(): ?WhatsappPlantilla
    {
        $plantilla = WhatsappAjuste::actual()->plantilla
            ?? WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::RECORDATORIO_PAGO)->first();

        return $plantilla?->activa === true ? $plantilla : null;
    }

    public function ultimoRecordatorio(Paquete $paquete): ?WhatsappEnvio
    {
        return $paquete->envios()->recordatoriosEnviados()->first();
    }

    /**
     * Recordatorio que manda una persona desde el paquete.
     */
    public function recordatorioManual(Paquete $paquete, WhatsappPlantilla $plantilla, User $usuario): WhatsappEnvio
    {
        return $this->entregar($this->registrar($paquete, $plantilla, MotivoEnvio::Manual, ['user_id' => $usuario->id]));
    }

    /**
     * Aviso al crear un paquete o al cambiar su estado, según las reglas.
     * Devolver un paquete a Pendiente es una corrección: no se vuelve a avisar.
     */
    public function porCambioDeEstado(Paquete $paquete, bool $recienCreado): ?WhatsappEnvio
    {
        if (self::$enSilencio || ($paquete->estado === EstadoPaquete::Pendiente && ! $recienCreado)) {
            return null;
        }

        $plantilla = $this->plantillaAlPasarA($paquete->estado);

        return $plantilla !== null
            ? $this->entregar($this->registrar($paquete, $plantilla, MotivoEnvio::Estado, ['user_id' => auth()->id()]))
            : null;
    }

    /**
     * El mensaje que se le manda al cliente cuando su paquete llega a ese
     * estado, si administración tiene activa la regla.
     */
    public function plantillaAlPasarA(EstadoPaquete $estado): ?WhatsappPlantilla
    {
        $plantilla = WhatsappReglaEstado::query()
            ->with('plantilla')
            ->where('estado', $estado)
            ->where('activa', true)
            ->first()
            ?->plantilla;

        return $plantilla?->activa === true ? $plantilla : null;
    }

    /**
     * Recordatorio diario. Devuelve null si se omite porque ese paquete ya
     * tuvo un recordatorio hoy (automático o mandado a mano).
     */
    public function porVencimiento(Paquete $paquete, WhatsappPlantilla $plantilla, WhatsappEjecucion $ejecucion): ?WhatsappEnvio
    {
        $hoy = CarbonImmutable::today();

        $yaRecordado = $paquete->envios()
            ->recordatoriosEnviados()
            ->where('created_at', '>=', $hoy)
            ->exists();

        if ($yaRecordado) {
            return null;
        }

        $envio = $this->registrar($paquete, $plantilla, MotivoEnvio::Vencimiento, [
            'ejecucion_id' => $ejecucion->getKey(),
            'clave_unica'  => "vencimiento:{$paquete->getKey()}:{$hoy->toDateString()}",
        ]);

        return $envio->wasRecentlyCreated ? $this->entregar($envio) : null;
    }

    /**
     * Vuelve a intentar un envío fallido, con el teléfono que el cliente
     * tenga ahora (lo más común es que estuviera mal escrito).
     */
    public function reintentar(WhatsappEnvio $envio): WhatsappEnvio
    {
        $telefono = $envio->paquete !== null ? $this->telefono($envio->paquete) : null;

        $envio->update([
            'telefono' => $telefono,
            'desde'    => $this->numeros->origenDe($envio->paquete?->vendedor_id),
            'estado'   => $telefono !== null ? EstadoEnvio::EnCola : EstadoEnvio::Fallido,
            'error'    => $telefono !== null ? null : self::errorDeTelefono(),
            ...$this->contenidoVigente($envio),
        ]);

        return $this->entregar($envio);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function registrar(Paquete $paquete, WhatsappPlantilla $plantilla, MotivoEnvio $motivo, array $extra): WhatsappEnvio
    {
        $telefono = $this->telefono($paquete);

        $datos = [
            'paquete_id'      => $paquete->getKey(),
            'plantilla_id'    => $plantilla->getKey(),
            'plantilla_clave' => $plantilla->clave,
            'mensaje'         => $plantilla->mensajePara($paquete),
            'parametros'      => $plantilla->parametrosPara($paquete),
            'telefono'        => $telefono,
            'desde'           => $this->numeros->origenDe($paquete->vendedor_id),
            'motivo'          => $motivo,
            'estado'          => $telefono !== null ? EstadoEnvio::EnCola : EstadoEnvio::Fallido,
            'error'           => $telefono !== null ? null : self::errorDeTelefono(),
            'simulado'        => $this->canal->esSimulado(),
            ...$extra,
        ];

        // La clave única la garantiza la base de datos, aunque dos procesos corran a la vez
        return isset($extra['clave_unica'])
            ? WhatsappEnvio::query()->createOrFirst(['clave_unica' => $extra['clave_unica']], $datos)
            : WhatsappEnvio::query()->create($datos);
    }

    private function entregar(WhatsappEnvio $envio): WhatsappEnvio
    {
        if ($envio->estado !== EstadoEnvio::EnCola) {
            return $envio;
        }

        // En modo de prueba no hay red de por medio: se resuelve al momento
        // y no hace falta tener Horizon corriendo.
        if ($this->canal->esSimulado()) {
            EnviarMensajeWhatsApp::dispatchSync($envio);
        } else {
            EnviarMensajeWhatsApp::dispatch($envio)->afterCommit();
        }

        return $envio->refresh();
    }

    /**
     * El texto se arma de nuevo al reintentar: Meta manda la plantilla como
     * está hoy, y Envíos tiene que mostrar lo que de verdad recibió el cliente.
     *
     * @return array<string, mixed>
     */
    private function contenidoVigente(WhatsappEnvio $envio): array
    {
        $plantilla = WhatsappPlantilla::query()->where('clave', $envio->plantilla_clave)->first();

        if ($plantilla === null || $envio->paquete === null) {
            return [];
        }

        return [
            'mensaje'    => $plantilla->mensajePara($envio->paquete),
            'parametros' => $plantilla->parametrosPara($envio->paquete),
        ];
    }

    private function telefono(Paquete $paquete): ?string
    {
        $numero = ClienteTelefono::query()
            ->where('cliente_id', $paquete->cliente_id)
            ->orderByDesc('es_principal')
            ->orderBy('id')
            ->value('numero');

        $numero = is_string($numero) ? $numero : null;

        return ClienteTelefono::sirveParaWhatsApp($numero) ? $numero : null;
    }

    private static function errorDeTelefono(): string
    {
        return 'El cliente no tiene un teléfono válido.';
    }
}
