<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paquetes', function (Blueprint $table): void {
            $table->id();
            // PKG-015093 — se asigna al crear, a partir del id
            $table->string('codigo', 20)->nullable()->unique();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('descripcion')->nullable();
            $table->decimal('precio', 12, 2);
            $table->unsignedSmallInteger('cantidad_prendas')->default(1);
            $table->unsignedSmallInteger('dias_gracia')->default(0);
            // Fecha de creación + días base + días de gracia
            $table->date('vence_at');
            $table->string('estado', 20)->default('pendiente');
            $table->timestamp('pagado_at')->nullable();
            $table->timestamp('despachado_at')->nullable();
            $table->timestamp('abandonado_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Consultas frecuentes del escritorio, pagos y métricas
            $table->index(['estado', 'vence_at']);
            $table->index('cliente_id');
            $table->index('vendedor_id');
            $table->index('created_at');
            $table->index('pagado_at');
            $table->index('despachado_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paquetes');
    }
};
