<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lo último que Meta sabe de cada plantilla: solo se manda si está
        // aprobada y el texto sigue siendo el mismo
        Schema::table('whatsapp_plantillas', function (Blueprint $table): void {
            $table->string('meta_id', 60)->nullable()->unique();
            $table->string('meta_estado', 30)->nullable();
            $table->text('meta_cuerpo')->nullable();
            $table->text('meta_motivo')->nullable();
        });

        Schema::table('whatsapp_numeros', function (Blueprint $table): void {
            // Identificador del número en Meta (Phone Number ID); sin él no puede mandar
            $table->string('meta_id', 60)->nullable()->unique();
        });

        Schema::table('whatsapp_envios', function (Blueprint $table): void {
            // Valores de las variables, como los pide Meta
            $table->json('parametros')->nullable();
            $table->timestamp('entregado_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_envios', function (Blueprint $table): void {
            $table->dropColumn(['parametros', 'entregado_at']);
        });

        Schema::table('whatsapp_numeros', function (Blueprint $table): void {
            $table->dropColumn('meta_id');
        });

        Schema::table('whatsapp_plantillas', function (Blueprint $table): void {
            $table->dropColumn(['meta_id', 'meta_estado', 'meta_cuerpo', 'meta_motivo']);
        });
    }
};
