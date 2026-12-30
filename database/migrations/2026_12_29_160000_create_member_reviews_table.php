<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla de opiniones que los socios escriben desde su portal (ver App\Models\MemberReview)
     * y la marca de quién cerró la invitación a opinar.
     */
    public function up(): void
    {
        Schema::create('member_reviews', function (Blueprint $table) {
            $table->id();
            // Una por socio; si el socio se borra del todo, su opinión se va con él.
            $table->foreignId('client_id')->unique()->constrained()->cascadeOnDelete();
            // De 1 a 5.
            $table->unsignedTinyInteger('estrellas');
            // Lo que escribió.
            $table->string('texto', 300);
            // Ver App\Enums\ReviewStatusEnum: nada sale en la página sin que un administrador la publique.
            $table->string('estado')->default('pendiente')->index();
            // Quién decidió y cuándo. Vacíos: todavía nadie la revisó.
            $table->foreignId('revisada_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('revisada_at')->nullable();
            $table->timestamps();
        });

        Schema::table('clients', function (Blueprint $table) {
            // Cuándo cerró la tarjeta "¿Cómo la estás pasando?" del portal. Con fecha, no aparece más.
            $table->dateTime('invitacion_opinion_cerrada_at')->nullable();
        });
    }

    /**
     * Borra la tabla de opiniones y la marca de la invitación.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_reviews');

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('invitacion_opinion_cerrada_at');
        });
    }
};
