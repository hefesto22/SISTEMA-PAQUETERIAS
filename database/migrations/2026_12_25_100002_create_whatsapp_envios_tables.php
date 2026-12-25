<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada corrida del recordatorio diario (una por fecha)
        Schema::create('whatsapp_ejecuciones', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha')->unique();
            $table->string('estado', 20);
            $table->unsignedInteger('omitidos')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('iniciada_at');
            $table->timestamp('terminada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_envios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('paquete_id')->constrained('paquetes')->cascadeOnDelete();
            $table->foreignId('plantilla_id')->nullable()->constrained('whatsapp_plantillas')->nullOnDelete();
            $table->foreignId('ejecucion_id')->nullable()->constrained('whatsapp_ejecuciones')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Copia de lo que se mandó: la plantilla puede cambiar después
            $table->string('plantilla_clave', 60);
            $table->text('mensaje');
            $table->string('telefono', 20)->nullable();
            $table->string('motivo', 20);
            $table->string('estado', 20);
            $table->text('error')->nullable();
            $table->string('externo_id', 191)->nullable()->index();
            // true = lo procesó el canal de prueba, no le llegó a nadie
            $table->boolean('simulado')->default(false);
            // Evita mandar dos veces el mismo aviso de vencimiento en un día
            $table->string('clave_unica', 80)->nullable()->unique();
            $table->timestamp('enviado_at')->nullable();
            $table->timestamp('leido_at')->nullable();
            $table->timestamps();

            $table->index(['paquete_id', 'created_at']);
            $table->index(['estado', 'created_at']);
            $table->index('created_at');
            $table->index('ejecucion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_envios');
        Schema::dropIfExists('whatsapp_ejecuciones');
    }
};
