<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el catálogo de ejercicios.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - exercises: nombre único (también entre los dados de baja), grupo muscular, indicaciones,
     *   foto y enlace de YouTube opcionales, y baja lógica (las rutinas viejas conservan el ejercicio).
     */
    public function up(): void
    {
        // Catálogo de ejercicios.
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            // Nombre que ve el socio en su rutina; no se repite.
            $table->string('nombre', 120)->unique();
            // Valor de App\Enums\MuscleGroupEnum; se filtra por él.
            $table->string('grupo_muscular', 32)->index();
            // Cómo se hace: postura, respiración, errores comunes (opcional).
            $table->text('indicaciones')->nullable();
            // Foto liviana (disco public, carpeta exercises), opcional.
            $table->string('imagen_path')->nullable();
            // Enlace de YouTube con el video del ejercicio, opcional. Los videos no se suben.
            $table->string('video_url')->nullable();
            $table->timestamps();
            // Baja lógica: no se ofrece en rutinas nuevas, pero las viejas lo siguen mostrando.
            $table->softDeletes();
        });
    }

    /**
     * Borra el catálogo de ejercicios.
     */
    public function down(): void
    {
        // Borra la tabla.
        Schema::dropIfExists('exercises');
    }
};
