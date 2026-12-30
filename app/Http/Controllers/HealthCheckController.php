<?php

namespace App\Http\Controllers;

use App\Support\CronSignal;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * /up/full: estado del sitio para un monitoreo externo, que avisa por mail si deja de responder 200.
 *
 * La ruta /up de Laravel solo dice que la aplicación arranca. Esta revisa además la base, que se
 * pueda escribir en storage y que las tareas automáticas estén corriendo.
 *
 * Se registra sin el grupo "web" (ver bootstrap/app.php): las sesiones están en la base, y con la
 * base caída la respuesta sería un error 500 en vez de este 503.
 */
class HealthCheckController extends Controller
{
    /**
     * Revisa el sitio y responde ok o falla.
     *
     * Precondiciones:
     * - Ninguna: cada revisión atrapa sus propios errores.
     *
     * Postcondiciones:
     * - 200 {"estado":"ok"} si responde la base, se puede escribir en storage y hay una señal reciente
     *   del cron (ver CronSignal); si no, 503 {"estado":"falla"}.
     * - Nunca muestra qué falló. No deja nada escrito (el archivo de prueba se borra) y la respuesta
     *   no se guarda en ninguna caché.
     *
     * @return JsonResponse La respuesta.
     */
    public function __invoke(): JsonResponse
    {
        // Las tres revisiones tienen que dar bien.
        $ok = $this->databaseResponds() && $this->storageIsWritable() && CronSignal::isRecent();

        // Solo el resultado, sin detalles.
        return response()
            ->json(['estado' => $ok ? 'ok' : 'falla'], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Indica si la base responde a una consulta.
     */
    private function databaseResponds(): bool
    {
        try {
            // La consulta más simple posible.
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            // Sin conexión.
            return false;
        }
    }

    /**
     * Indica si se puede escribir en storage (permisos y espacio en disco).
     */
    private function storageIsWritable(): bool
    {
        // Archivo de prueba con nombre único, por si llegan dos consultas juntas.
        $probe = storage_path('framework/salud-'.Str::random(8));

        // Lo escribe y lo borra; con el disco lleno no llega a escribir todo.
        $written = @file_put_contents($probe, 'ok') === 2;
        @unlink($probe);

        return $written;
    }
}
