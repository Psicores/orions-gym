<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suma hasta cuándo sirve el certificado de salud. Los socios que ya existen quedan sin fecha:
     * su certificado figura "Sin fecha", no vencido.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Último día en que vale (inclusive). Opcional.
            $table->date('certificado_salud_vencimiento')->nullable()->after('certificado_salud_path');
        });
    }

    /**
     * Saca la columna (se pierden las fechas cargadas).
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('certificado_salud_vencimiento');
        });
    }
};
