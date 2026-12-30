<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el registro de progreso: los días que el socio marcó como hechos y
     * la carga que usó en cada ejercicio.
     *
     * Precondiciones:
     * - Existen las tablas clients, routines, routine_days, routine_lines y exercises.
     *
     * Postcondiciones:
     * - routine_sessions: un día hecho (socio, rutina, día, fecha), con el nombre del día copiado
     *   por si después se borra o se renombra; uno solo por socio, día y fecha.
     * - routine_session_entries: carga en kg de cada ejercicio de ese día (solo los que anotó).
     */
    public function up(): void
    {
        // Días hechos.
        Schema::create('routine_sessions', function (Blueprint $table) {
            $table->id();
            // Socio; si se borra, se borra su progreso.
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            // Rutina de la que era el día.
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            // Día hecho; si se borra del editor, el registro queda con el nombre copiado.
            $table->foreignId('routine_day_id')->nullable()->constrained()->nullOnDelete();
            // Nombre del día cuando se hizo.
            $table->string('dia_nombre', 60);
            // Fecha en que lo hizo.
            $table->date('fecha');
            $table->timestamps();
            // Un registro por socio, día y fecha (marcarlo de nuevo lo actualiza).
            $table->unique(['client_id', 'routine_day_id', 'fecha']);
            // El último día hecho de una rutina.
            $table->index(['routine_id', 'fecha']);
        });

        // Cargas anotadas.
        Schema::create('routine_session_entries', function (Blueprint $table) {
            $table->id();
            // Día hecho al que pertenece; se borra con él.
            $table->foreignId('routine_session_id')->constrained()->cascadeOnDelete();
            // Ejercicio (la evolución se mira por ejercicio, aunque cambie la rutina).
            $table->foreignId('exercise_id')->constrained()->restrictOnDelete();
            // Renglón de la rutina, si sigue existiendo.
            $table->foreignId('routine_line_id')->nullable()->constrained()->nullOnDelete();
            // Carga usada, en kg.
            $table->decimal('carga_kg', 6, 2);
            $table->timestamps();
        });
    }

    /**
     * Borra las tablas de progreso.
     */
    public function down(): void
    {
        // En orden inverso, por las claves foráneas.
        Schema::dropIfExists('routine_session_entries');
        Schema::dropIfExists('routine_sessions');
    }
};
