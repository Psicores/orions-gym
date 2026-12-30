<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Señal del cron: la hora de la última vez que una tarea automática corrió de verdad.
 *
 * La deja el comando cron:signal, que el scheduler lanza igual que a las tareas de la madrugada. Por
 * eso, si esas no pueden correr (cron detenido, PHP equivocado, proc_open bloqueada), la señal
 * envejece. La mira /up/full (ver HealthCheckController).
 *
 * Se guarda en un archivo y no en la caché, para que "optimize:clear" no la borre y para que una
 * falla de la base no parezca una falla del cron.
 */
class CronSignal
{
    /** Minutos sin señal a partir de los cuales se avisa: llega cada 5, se tolera que falten dos. */
    public const int MAX_MINUTES = 15;

    /**
     * Anota que una tarea corrió, ahora.
     *
     * Postcondiciones:
     * - Devuelve true si la hora quedó guardada; false si no se pudo escribir. No lanza nada.
     */
    public static function record(): bool
    {
        // Solo la hora, en segundos.
        return @file_put_contents(self::path(), (string) now()->getTimestamp(), LOCK_EX) !== false;
    }

    /**
     * Indica si las tareas automáticas están corriendo.
     *
     * Postcondiciones:
     * - true si la última señal tiene MAX_MINUTES minutos o menos.
     * - false si es más vieja, si nunca hubo o si el archivo no se puede leer. No modifica nada.
     */
    public static function isRecent(): bool
    {
        // Contenido del archivo, o false si no está.
        $signal = @file_get_contents(self::path());

        // Sin una hora válida no hay señal.
        if ($signal === false || ! ctype_digit($signal)) {
            return false;
        }

        // Tiene que ser de hace poco.
        return Carbon::createFromTimestamp((int) $signal)->greaterThanOrEqualTo(now()->subMinutes(self::MAX_MINUTES));
    }

    /** Ruta del archivo: fuera de las carpetas que se copian. */
    private static function path(): string
    {
        return config('gym.cron_signal_path');
    }
}
