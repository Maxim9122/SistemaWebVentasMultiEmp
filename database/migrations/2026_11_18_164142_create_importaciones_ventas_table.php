<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('importaciones_ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nombre_archivo');
            $table->unsignedInteger('ventas_creadas_count')->default(0);
            $table->unsignedInteger('clientes_creados_count')->default(0);
            $table->decimal('monto_total_importado', 14, 2)->default(0);
            $table->unsignedInteger('errores_count')->default(0);
            $table->timestamp('revertida_at')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('importaciones_ventas');
    }
};
