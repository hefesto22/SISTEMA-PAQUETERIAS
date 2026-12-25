<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_plantillas', function (Blueprint $table): void {
            $table->id();
            // paquete_listo — el nombre con el que se registra en WhatsApp
            $table->string('clave', 60)->unique();
            $table->string('nombre', 100);
            $table->text('cuerpo');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_plantillas');
    }
};
