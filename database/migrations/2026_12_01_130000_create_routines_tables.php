<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea las rutinas: la rutina, sus días y los renglones de cada día.
     *
     * Precondiciones:
     * - Existen las tablas clients, users y exercises.
     *
     * Postcondiciones:
     * - routines: nombre, objetivo y notas; o es una plantilla (es_plantilla, sin socio) o es la
     *   rutina de un socio (client_id), con la plantilla de la que salió, quién la armó, y fechas
     *   de inicio y de fin (sin fin = la activa). Baja lógica.
     * - routine_days: días de una rutina con nombre libre (Día A · Piernas) y orden; se borran con
     *   la rutina.
     * - routine_lines: renglones de un día (ejercicio, orden, series, repeticiones o tiempo,
     *   descanso, carga y nota); se borran con el día. Un ejercicio usado no se puede borrar
     *   definitivamente (solo darse de baja).
     */
    public function up(): void
    {
        // Rutinas y plantillas.
        Schema::create('routines', function (Blueprint $table) {
            $table->id();
            // Nombre: "Principiante 3 días", "Hipertrofia".
            $table->string('nombre', 120);
            // Para qué es (opcional): "Bajar de peso", "Fuerza".
            $table->string('objetivo', 255)->nullable();
            // Indicaciones generales (entrada en calor, frecuencia...).
            $table->text('notas')->nullable();
            // true: plantilla que se copia; false: rutina de un socio.
            $table->boolean('es_plantilla')->default(false)->index();
            // Socio dueño de la rutina (null en las plantillas). Si se borra el socio, se borran sus rutinas.
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            // Plantilla de la que se copió (opcional); si se borra, queda en null.
            $table->foreignId('template_id')->nullable()->constrained('routines')->nullOnDelete();
            // Quién la armó; si se borra la cuenta, queda en null.
            $table->foreignId('creada_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Desde cuándo la usa el socio.
            $table->date('fecha_inicio')->nullable();
            // Hasta cuándo: null = la rutina activa del socio; con fecha = historial.
            $table->date('fecha_fin')->nullable();
            $table->timestamps();
            // Baja lógica.
            $table->softDeletes();
            // La rutina activa de un socio se busca por socio y fin.
            $table->index(['client_id', 'fecha_fin']);
        });

        // Días de cada rutina.
        Schema::create('routine_days', function (Blueprint $table) {
            $table->id();
            // Rutina a la que pertenece; se borra con ella.
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            // Nombre libre: "Día A · Piernas".
            $table->string('nombre', 60);
            // Posición dentro de la rutina.
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        // Renglones (ejercicios) de cada día.
        Schema::create('routine_lines', function (Blueprint $table) {
            $table->id();
            // Día al que pertenece; se borra con él.
            $table->foreignId('routine_day_id')->constrained()->cascadeOnDelete();
            // Ejercicio del catálogo; no se puede borrar mientras se use (tiene baja lógica).
            $table->foreignId('exercise_id')->constrained()->restrictOnDelete();
            // Posición dentro del día.
            $table->unsignedSmallInteger('orden')->default(0);
            // Cantidad de series (opcional).
            $table->unsignedSmallInteger('series')->nullable();
            // Repeticiones o tiempo, como texto: "10-12", "15", "30 s".
            $table->string('repeticiones', 30)->nullable();
            // Descanso entre series: "90 s", "1 min".
            $table->string('descanso', 30)->nullable();
            // Carga sugerida: "20 kg", "RPE 7".
            $table->string('carga', 30)->nullable();
            // Aclaración para el socio.
            $table->string('nota', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Borra las tablas de rutinas.
     */
    public function down(): void
    {
        // En orden inverso, por las claves foráneas.
        Schema::dropIfExists('routine_lines');
        Schema::dropIfExists('routine_days');
        Schema::dropIfExists('routines');
    }
};
