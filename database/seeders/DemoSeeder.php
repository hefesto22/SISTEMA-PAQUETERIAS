<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EstadoEnvio;
use App\Enums\MotivoEnvio;
use App\Models\Cliente;
use App\Models\Paquete;
use App\Models\User;
use App\Models\WhatsappEnvio;
use App\Models\WhatsappPlantilla;
use App\Services\AvisosWhatsApp;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de muestra para revisar el sistema en local: vendedoras,
 * clientes y unos 250 paquetes repartidos en los últimos 75 días,
 * con estados creíbles según su antigüedad.
 *
 * Usuarios (contraseña 12345678, SOLO en local):
 *   administracion@demo.test  → rol admin
 *   vendedora1@demo.test …    → rol vendedor
 */
class DemoSeeder extends Seeder
{
    private const CONTRASENA = '12345678';

    private const VENDEDORAS = [
        'Alejandra Mejía',
        'Karla Rivera',
        'Daniela Paz',
        'Gabriela Fúnez',
        'Sofía Castellanos',
    ];

    private const CLIENTES = 60;

    private const PAQUETES = 250;

    private const DIAS_HISTORIA = 75;

    public function run(): void
    {
        if (Cliente::query()->withTrashed()->exists()) {
            $this->command?->warn('Ya hay clientes registrados: se omiten los datos de muestra.');

            return;
        }

        // Sin avisos: son paquetes inventados con fechas pasadas
        AvisosWhatsApp::enSilencio(fn () => DB::transaction(function (): void {
            $this->usuario('administracion@demo.test', 'Administración', User::ROL_ADMIN);

            $vendedoras = collect(self::VENDEDORAS)
                ->values()
                ->map(fn (string $nombre, int $i): User => $this->usuario('vendedora'.($i + 1).'@demo.test', $nombre, User::ROL_VENDEDOR));

            $clientes = $this->clientes($vendedoras);

            $this->paquetes($clientes);
            $this->envios();
        }));

        $this->command?->info('✓ Datos de muestra: '.count(self::VENDEDORAS).' vendedoras, '.self::CLIENTES.' clientes, '.self::PAQUETES.' paquetes.');
        $this->command?->info('  Acceso: administracion@demo.test o vendedora1@demo.test, contraseña '.self::CONTRASENA);
    }

    private function usuario(string $email, string $nombre, string $rol): User
    {
        $usuario = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name'              => $nombre,
                'password'          => Hash::make(self::CONTRASENA),
                'is_active'         => true,
                'email_verified_at' => now(),
            ],
        );

        $usuario->syncRoles([$rol]);

        return $usuario;
    }

    /**
     * @param Collection<int, User> $vendedoras
     *
     * @return Collection<int, Cliente>
     */
    private function clientes(Collection $vendedoras): Collection
    {
        $clientes = [];

        for ($i = 0; $i < self::CLIENTES; $i++) {
            $factory = Cliente::factory()
                ->deVendedor($vendedoras->random())
                ->conTelefono();

            // La mayoría tiene dirección de envío; algunos, un segundo teléfono
            if (fake()->boolean(75)) {
                $factory = $factory->conDireccion();
            }

            /** @var Cliente $cliente */
            $cliente = $factory->create();

            if (fake()->boolean(20)) {
                $cliente->telefonos()->create([
                    'numero'       => ClienteFactory::telefonoAleatorio(),
                    'es_principal' => false,
                ]);
            }

            $clientes[] = $cliente;
        }

        return collect($clientes);
    }

    /**
     * Los paquetes recientes suelen estar pendientes; los viejos, despachados.
     * Algunos clientes compran más que otros (para el top 10).
     *
     * @param Collection<int, Cliente> $clientes
     */
    private function paquetes(Collection $clientes): void
    {
        $frecuentes = $clientes->random(12);

        for ($i = 0; $i < self::PAQUETES; $i++) {
            $cliente = fake()->boolean(40) ? $frecuentes->random() : $clientes->random();
            $dias = fake()->numberBetween(0, self::DIAS_HISTORIA);

            $factory = Paquete::factory()
                ->for($cliente)
                ->creadoHace($dias)
                ->conGracia((int) fake()->randomElement([0, 0, 0, 0, 0, 3, 5, 7]));

            $estado = $this->estadoSegunAntiguedad($dias);

            $factory = match ($estado) {
                'pagado'     => $factory->pagado(),
                'despachado' => $factory->despachado(),
                'abandonado' => $factory->abandonado(),
                default      => $factory,
            };

            $factory->create();
        }
    }

    /**
     * Mensajes de muestra de los últimos días, marcados como de prueba.
     */
    private function envios(): void
    {
        $plantillas = WhatsappPlantilla::query()->get()->keyBy('clave');

        $paquetes = Paquete::query()
            ->with(['cliente.telefonoPrincipal', 'vendedor'])
            ->where('created_at', '>=', now()->subDays(25))
            ->oldest()
            ->get();

        foreach ($paquetes as $paquete) {
            $this->envio($paquete, $plantillas->get(WhatsappPlantilla::PAQUETE_LISTO), MotivoEnvio::Estado, $paquete->created_at);

            $recordatorio = CarbonImmutable::parse($paquete->vence_at)->subDays(2)->setTime(9, 0);

            if ($paquete->pagado_at === null || $recordatorio->lessThan($paquete->pagado_at)) {
                $motivo = fake()->boolean(80) ? MotivoEnvio::Vencimiento : MotivoEnvio::Manual;
                $this->envio($paquete, $plantillas->get(WhatsappPlantilla::RECORDATORIO_PAGO), $motivo, $recordatorio);
            }

            if ($paquete->pagado_at !== null) {
                $this->envio($paquete, $plantillas->get(WhatsappPlantilla::PAQUETE_PAGADO), MotivoEnvio::Estado, $paquete->pagado_at);
            }
        }
    }

    private function envio(Paquete $paquete, ?WhatsappPlantilla $plantilla, MotivoEnvio $motivo, ?CarbonInterface $momento): void
    {
        if ($plantilla === null || $momento === null || $momento->isFuture()) {
            return;
        }

        $estado = match (true) {
            fake()->boolean(4)  => EstadoEnvio::Fallido,
            fake()->boolean(70) => EstadoEnvio::Leido,
            default             => EstadoEnvio::Enviado,
        };

        $envio = new WhatsappEnvio([
            'paquete_id'      => $paquete->getKey(),
            'plantilla_id'    => $plantilla->getKey(),
            'plantilla_clave' => $plantilla->clave,
            // Como se leía ese día: "vence en 2 días"
            'mensaje'    => CarbonImmutable::withTestNow($momento, fn (): string => $plantilla->mensajePara($paquete)),
            'telefono'   => $paquete->cliente?->telefonoPrincipal?->numero,
            'motivo'     => $motivo,
            'user_id'    => $motivo === MotivoEnvio::Manual ? $paquete->vendedor_id : null,
            'estado'     => $estado,
            'error'      => $estado === EstadoEnvio::Fallido ? 'El número no tiene WhatsApp.' : null,
            'simulado'   => true,
            'enviado_at' => $estado === EstadoEnvio::Fallido ? null : $momento,
            'leido_at'   => $estado === EstadoEnvio::Leido ? $momento : null,
        ]);

        $envio->forceFill(['created_at' => $momento, 'updated_at' => $momento])->save();
    }

    private function estadoSegunAntiguedad(int $dias): string
    {
        $pesos = match (true) {
            $dias <= 7  => ['pendiente' => 55, 'pagado' => 35, 'despachado' => 10, 'abandonado' => 0],
            $dias <= 20 => ['pendiente' => 25, 'pagado' => 30, 'despachado' => 42, 'abandonado' => 3],
            default     => ['pendiente' => 10, 'pagado' => 12, 'despachado' => 70, 'abandonado' => 8],
        };

        $tiro = fake()->numberBetween(1, array_sum($pesos));

        foreach ($pesos as $estado => $peso) {
            $tiro -= $peso;

            if ($tiro <= 0) {
                return $estado;
            }
        }

        return 'pendiente';
    }
}
