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
        Schema::table('pedidos', function (Blueprint $table) {
            // Una venta cargada por "Importar ventas" (cuenta corriente de
            // otro sistema) no tiene caja_id ni medios de pago reales detrás
            // — queda "congelada" (solo consulta): VentaController bloquea
            // edit()/update()/confirmarReapertura() cuando esto es true,
            // pero anularRemito() sigue permitido (invalidar no es reabrir).
            $table->boolean('importado')->default(false)->after('estado');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn('importado');
        });
    }
};
