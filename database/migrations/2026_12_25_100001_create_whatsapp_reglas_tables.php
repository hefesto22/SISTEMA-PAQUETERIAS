<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aviso de vencimiento: una sola fila con la configuración vigente
        Schema::create('whatsapp_ajustes', function (Blueprint $table): void {
            $table->id();
            $table->boolean('vencimiento_activo')->default(false);
            $table->foreignId('vencimiento_plantilla_id')->nullable()->constrained('whatsapp_plantillas')->restrictOnDelete();
            $table->string('vencimiento_hora', 5)->default('09:00');
            // Días respecto al vencimiento: -2 = dos días antes, 0 = el día que vence, 1 = un día después
            $table->json('vencimiento_dias');
            $table->timestamps();
        });

        // Aviso por cambio de estado: una fila por estado
        Schema::create('whatsapp_reglas_estado', function (Blueprint $table): void {
            $table->id();
            $table->string('estado', 20)->unique();
            $table->boolean('activa')->default(false);
            $table->foreignId('plantilla_id')->nullable()->constrained('whatsapp_plantillas')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reglas_estado');
        Schema::dropIfExists('whatsapp_ajustes');
    }
};
