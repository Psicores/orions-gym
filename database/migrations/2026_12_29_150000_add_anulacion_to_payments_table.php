<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anular y corregir pagos de cuota sin borrarlos.
     *
     * membresia_antes y membresia_despues guardan cómo estaban la membresía y el cliente alrededor
     * del cobro: con eso, al anular, se deshace solo lo que cambió ese pago. Los pagos que ya
     * existen quedan sin esos datos: se pueden anular, pero la membresía se revisa a mano.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('monto_esperado', 10, 2)->nullable()->after('monto');
            $table->json('membresia_antes')->nullable();
            $table->json('membresia_despues')->nullable();
            $table->dateTime('anulado_at')->nullable()->index();
            $table->foreignId('anulado_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_anulacion')->nullable();
            $table->foreignId('corrige_payment_id')->nullable()->constrained('payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('corrige_payment_id');
            $table->dropConstrainedForeignId('anulado_por_user_id');
            $table->dropIndex(['anulado_at']);
            $table->dropColumn(['monto_esperado', 'membresia_antes', 'membresia_despues', 'anulado_at', 'motivo_anulacion']);
        });
    }
};
