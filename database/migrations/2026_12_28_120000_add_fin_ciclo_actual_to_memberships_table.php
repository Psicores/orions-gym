<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el último día del mes en curso para las membresías con meses pagados por adelantado.
     *
     * Es null cuando no hay nada adelantado: ahí el mes en curso termina en fecha_vencimiento.
     */
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->date('fin_ciclo_actual')->nullable()->after('fecha_vencimiento')->index();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropIndex(['fin_ciclo_actual']);
            $table->dropColumn('fin_ciclo_actual');
        });
    }
};
