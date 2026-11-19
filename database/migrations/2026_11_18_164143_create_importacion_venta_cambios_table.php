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
        Schema::create('importacion_venta_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('importaciones_ventas')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            // Solo informativo (ver ImportacionVentaController::deshacer()):
            // a diferencia de Productos/Clientes, acá nunca hace falta
            // "datos_anteriores" porque cada venta importada SIEMPRE crea un
            // Pedido nuevo, nunca actualiza uno existente — el único
            // deshacer posible es borrar.
            $table->boolean('cliente_fue_creado')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('importacion_venta_cambios');
    }
};
