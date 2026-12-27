<?php

use App\Models\Client;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Saca los puntos, comas, guiones y espacios de los DNI ya cargados, para que queden igual que
     * los nuevos.
     *
     * Precondiciones:
     * - Existe la tabla clients con la columna dni.
     *
     * Postcondiciones:
     * - Cada DNI queda sin separadores (ver Client::cleanDni()), también el de los clientes dados
     *   de baja.
     * - Si sin separadores coincide con el de otro cliente (la misma persona cargada dos veces),
     *   queda como estaba y se anota en el log solo el id, para resolverlo a mano.
     * - No toca ninguna otra columna.
     */
    public function up(): void
    {
        // Recorre los clientes de a 200, directo en la tabla (sin eventos del modelo).
        DB::table('clients')->select(['id', 'dni'])->orderBy('id')->chunkById(200, function ($clients): void {
            foreach ($clients as $client) {
                $dni = Client::cleanDni($client->dni);

                // Ya estaba limpio, o no queda nada: no se toca.
                if ($dni === $client->dni || $dni === '') {
                    continue;
                }

                // Otro cliente ya tiene ese DNI: no se puede guardar porque es único.
                if (DB::table('clients')->where('dni', $dni)->where('id', '!=', $client->id)->exists()) {
                    Log::warning('DNI repetido al sacarle los puntos; revisar a mano.', ['client_id' => $client->id]);

                    continue;
                }

                DB::table('clients')->where('id', $client->id)->update(['dni' => $dni]);
            }
        });
    }

    /**
     * No hay vuelta atrás: no se guarda cómo estaba escrito cada DNI.
     */
    public function down(): void
    {
        // Nada que deshacer.
    }
};
