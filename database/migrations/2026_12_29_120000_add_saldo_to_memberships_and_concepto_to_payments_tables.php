<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pago de la cuota en partes: lo que falta pagar de cada membresía y para cuándo se acordó.
     *
     * payments.concepto distingue el pago que abre un mes (cuota) del que cancela lo que faltaba
     * (saldo): sin eso, un saldo pagado después del vencimiento renovaría la membresía sola.
     * Los pagos que ya existen quedan como cuota.
     */
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->decimal('saldo_pendiente', 10, 2)->default(0)->after('creditos_disponibles')->index();
            $table->date('saldo_vence')->nullable()->after('saldo_pendiente');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('concepto')->default('cuota')->after('monto');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropIndex(['saldo_pendiente']);
            $table->dropColumn(['saldo_pendiente', 'saldo_vence']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('concepto');
        });
    }
};
