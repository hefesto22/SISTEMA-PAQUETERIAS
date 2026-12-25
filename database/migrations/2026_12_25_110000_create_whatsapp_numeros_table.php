<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El número de WhatsApp de cada usuario: sus avisos salen de ahí
        Schema::create('whatsapp_numeros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('telefono', 20);
            // true = conectado en modo de prueba, sin pasar por Meta
            $table->boolean('simulado')->default(false);
            $table->timestamp('conectado_at');
            $table->timestamp('desconectado_at')->nullable();
            $table->timestamps();
        });

        // Un número no puede estar conectado en dos usuarios a la vez
        DB::statement('CREATE UNIQUE INDEX whatsapp_numeros_telefono_conectado ON whatsapp_numeros (telefono) WHERE desconectado_at IS NULL');

        Schema::table('whatsapp_envios', function (Blueprint $table): void {
            // Desde qué número salió (copia: el usuario puede cambiarlo después)
            $table->string('desde', 20)->nullable()->after('telefono');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_envios', function (Blueprint $table): void {
            $table->dropColumn('desde');
        });

        Schema::dropIfExists('whatsapp_numeros');
    }
};
