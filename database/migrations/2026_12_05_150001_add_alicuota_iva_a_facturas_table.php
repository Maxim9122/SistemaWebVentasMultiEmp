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
        Schema::table('facturas', function (Blueprint $table) {
            // Snapshot de la alícuota real usada en ESTA venta (null en
            // Factura C, que no discrimina IVA) — no una referencia a la
            // config de la empresa, para no alterar facturas ya emitidas si
            // el admin cambia el default después.
            $table->decimal('alicuota_iva', 4, 2)->nullable()->after('tipo_factura');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->dropColumn('alicuota_iva');
        });
    }
};
