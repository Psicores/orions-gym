<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aperturas en feriado: la lista fija de invitados (una marca en el cliente), cada feriado que
     * se abre y a quiénes se invitó ese día.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Está en la lista fija: viene marcado al cargar una apertura. Nadie lo está de entrada.
            $table->boolean('invitado_feriados')->default(false)->after('acepta_novedades');
        });

        Schema::create('holiday_openings', function (Blueprint $table) {
            $table->id();
            // Feriado que se abre: una sola apertura por día.
            $table->date('fecha')->unique();
            // Horario en que va a estar abierto.
            $table->time('desde');
            $table->time('hasta');
            // Aclaración para los invitados (opcional).
            $table->string('nota')->nullable();
            $table->timestamps();
        });

        Schema::create('client_holiday_opening', function (Blueprint $table) {
            $table->id();
            // Apertura. Si se borra, se borran sus invitaciones.
            $table->foreignId('holiday_opening_id')->constrained()->cascadeOnDelete();
            // Invitado.
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            // Cuándo se le avisó (null = falta avisarle).
            $table->timestamp('avisado_at')->nullable();
            // Una sola invitación por socio y apertura.
            $table->unique(['holiday_opening_id', 'client_id']);
        });
    }

    /**
     * Saca las tablas y la marca (se pierden la lista fija y las aperturas).
     */
    public function down(): void
    {
        Schema::dropIfExists('client_holiday_opening');
        Schema::dropIfExists('holiday_openings');

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('invitado_feriados');
        });
    }
};
