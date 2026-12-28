<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClienteTelefono;
use App\Models\WhatsappPlantilla;
use App\WhatsApp\CanalWhatsApp;
use App\WhatsApp\MensajeRechazadoException;
use App\WhatsApp\MensajeSaliente;
use App\WhatsApp\VariablesDePlantilla;
use Illuminate\Console\Command;
use Throwable;

/**
 * Comprueba la conexión con WhatsApp sin tocar ningún paquete: manda la
 * plantilla "paquete listo" con datos inventados y dice qué pasó.
 */
final class ProbarWhatsApp extends Command
{
    protected $signature = 'whatsapp:probar {telefono : A quién mandarle la prueba, por ejemplo 9999-9999}';

    protected $description = 'Manda un mensaje de prueba por WhatsApp para comprobar la conexión';

    public function handle(CanalWhatsApp $canal): int
    {
        if ($canal->esSimulado()) {
            $this->warn('WHATSAPP_CANAL está en "simulado": no se le manda nada a nadie.');

            return self::FAILURE;
        }

        $telefono = (string) $this->argument('telefono');

        if (! ClienteTelefono::sirveParaWhatsApp($telefono)) {
            $this->error('Escribe un número válido, de 8 dígitos o con código de país.');

            return self::FAILURE;
        }

        $plantilla = WhatsappPlantilla::query()->where('clave', WhatsappPlantilla::PAQUETE_LISTO)->first();

        if ($plantilla === null) {
            $this->error('Falta la plantilla "'.WhatsappPlantilla::PAQUETE_LISTO.'": corre los seeders.');

            return self::FAILURE;
        }

        try {
            $id = $canal->enviar(new MensajeSaliente(
                telefono: ClienteTelefono::internacional($telefono),
                texto: VariablesDePlantilla::ejemplo($plantilla->cuerpo),
                plantilla: $plantilla->clave,
                parametros: array_intersect_key(
                    VariablesDePlantilla::DISPONIBLES,
                    array_flip(VariablesDePlantilla::usadas($plantilla->cuerpo)),
                ),
            ));
        } catch (Throwable $e) {
            $this->error($e instanceof MensajeRechazadoException ? $e->getMessage() : 'WhatsApp no respondió: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Enviado a '.ClienteTelefono::formatear($telefono).". Revisa ese WhatsApp. ({$id})");

        return self::SUCCESS;
    }
}
