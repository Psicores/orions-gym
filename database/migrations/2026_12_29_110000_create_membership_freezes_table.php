<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla de congelamientos: cada vez que se pausó una membresía por vacaciones o
     * lesión, sin perder días ni clases (ver App\Models\Membership::freeze()).
     */
    public function up(): void
    {
        Schema::create('membership_freezes', function (Blueprint $table) {
            $table->id();
            // Membresía congelada; si se borra (solo se puede sin pagos), su historial se va con ella.
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            // Primer día sin contar.
            $table->date('desde');
            // Día en que se espera que vuelva: ese día ya puede entrar.
            $table->date('hasta_previsto')->index();
            // Día en que volvió de verdad. Vacío: sigue congelada.
            $table->date('reanudada_el')->nullable()->index();
            // Por qué (opcional).
            $table->string('motivo')->nullable();
            // Quién la congeló.
            $table->foreignId('congelada_por_user_id')->constrained('users')->restrictOnDelete();
            // Quién la reanudó. Vacío: volvió sola en la fecha prevista.
            $table->foreignId('reanudada_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Borra la tabla de congelamientos.
     */
    public function down(): void
    {
        Schema::dropIfExists('membership_freezes');
    }
};
