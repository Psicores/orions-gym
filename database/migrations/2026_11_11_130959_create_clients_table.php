<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('dni')->unique();
            $table->string('nombre');
            $table->string('apellido');
            $table->date('fecha_nacimiento');
            $table->string('cel');
            $table->string('email')->unique();
            // Contraseña del portal; vacía mientras el socio entra con su DNI.
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->string('foto_path')->nullable();
            $table->string('certificado_salud_path')->nullable();
            $table->text('observaciones_dolencias')->nullable();
            // Permiso para avisos de su cuenta por WhatsApp, y cuándo lo dio.
            $table->boolean('acepta_avisos_whatsapp')->default(false);
            $table->timestamp('acepta_avisos_whatsapp_at')->nullable();
            // Permiso para promociones, eventos y novedades, y cuándo lo dio.
            $table->boolean('acepta_novedades')->default(false);
            $table->timestamp('acepta_novedades_at')->nullable();
            // Desde dónde se registró el último cambio de permisos (ver ConsentOriginEnum).
            $table->string('consentimiento_origen', 30)->nullable();
            $table->string('estado')->default('inactivo')->index();
            $table->date('fecha_vencimiento')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
