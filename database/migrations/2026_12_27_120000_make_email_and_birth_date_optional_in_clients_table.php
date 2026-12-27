<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hace opcionales el email y la fecha de nacimiento, para poder importar socios de los que el
     * gimnasio no tiene esos datos (ver el comando clients:import) sin inventarlos.
     *
     * Precondiciones:
     * - Existe la tabla clients con las columnas email y fecha_nacimiento.
     *
     * Postcondiciones:
     * - email y fecha_nacimiento aceptan null. El email sigue siendo único cuando está cargado.
     * - No cambia ningún dato existente. El alta del panel los sigue pidiendo.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Mismo tipo, ahora opcional. El índice único no se toca: admite varios null.
            $table->string('email')->nullable()->change();
            // Mismo tipo, ahora opcional.
            $table->date('fecha_nacimiento')->nullable()->change();
        });
    }

    /**
     * Vuelve a exigir los dos datos.
     *
     * Precondiciones:
     * - Ningún cliente tiene email o fecha_nacimiento en null; si los hay, la base lo rechaza.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Vuelven a ser obligatorias.
            $table->string('email')->nullable(false)->change();
            $table->date('fecha_nacimiento')->nullable(false)->change();
        });
    }
};
