<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Estado de las copias de seguridad (config/backup.php): si se pueden hacer, cómo salió la última
 * y qué hay que avisar en el Escritorio.
 *
 * El resultado se guarda en un archivo y no en la caché, para que "optimize:clear" no lo borre.
 */
class BackupStatus
{
    /** Horas sin una copia exitosa a partir de las que se avisa: es diaria, se tolera que falte una. */
    public const int MAX_HOURS = 36;

    /**
     * Indica si están los datos necesarios para hacer copias.
     *
     * Postcondiciones:
     * - false si falta la contraseña del ZIP (irían sin cifrar) o, cuando van a Google Drive,
     *   alguna de sus tres credenciales. No modifica nada.
     */
    public static function isConfigured(): bool
    {
        // Nunca se sube una copia sin cifrar.
        if (blank(config('backup.backup.password'))) {
            return false;
        }

        // Otro destino no necesita las credenciales de Google.
        if (! in_array('google', config('backup.backup.destination.disks'), true)) {
            return true;
        }

        return filled(config('filesystems.disks.google.clientId'))
            && filled(config('filesystems.disks.google.clientSecret'))
            && filled(config('filesystems.disks.google.refreshToken'));
    }

    /**
     * Crea la carpeta de las copias si falta: el disco de Google Drive falla si no existe.
     *
     * Postcondiciones:
     * - La carpeta existe en cada destino. Si no se pudo crear, no lanza nada: la copia falla sola
     *   y queda registrada.
     */
    public static function ensureFolders(): void
    {
        foreach (config('backup.backup.destination.disks') as $disk) {
            rescue(fn () => Storage::disk($disk)->makeDirectory(config('backup.backup.name')), report: false);
        }
    }

    /** Anota que la copia salió bien, ahora. */
    public static function recordSuccess(): void
    {
        self::write(['succeeded_at' => now()->toIso8601String()]);
    }

    /** Anota que la copia o la limpieza falló, ahora. */
    public static function recordFailure(): void
    {
        self::write(['failed_at' => now()->toIso8601String()]);
    }

    /**
     * Lo que hay que avisar en el Escritorio.
     *
     * Postcondiciones:
     * - null si las copias andan bien, o si faltan configurar fuera de producción (ahí no corren).
     * - Si no, un texto que dice qué pasa: sin configurar, falló la última, nunca se hizo una o
     *   pasaron más de MAX_HOURS desde la última. No modifica nada.
     */
    public static function problem(): ?string
    {
        if (! self::isConfigured()) {
            return app()->isProduction() ? 'Las copias de seguridad en Google Drive todavía no están configuradas.' : null;
        }

        $status = self::read();
        $success = isset($status['succeeded_at']) ? Carbon::parse($status['succeeded_at']) : null;
        $failure = isset($status['failed_at']) ? Carbon::parse($status['failed_at']) : null;

        // Falló después de la última buena.
        if ($failure !== null && ($success === null || $failure->greaterThan($success))) {
            return "La última copia de seguridad falló el {$failure->format('d/m/Y H:i')}. Avisale a quien mantiene el sistema.";
        }

        if ($success === null) {
            return 'Todavía no se hizo ninguna copia de seguridad. Se hacen todas las noches a las 2:30.';
        }

        // No falló, pero dejó de correr.
        if ($success->lessThan(now()->subHours(self::MAX_HOURS))) {
            return "La última copia de seguridad es del {$success->format('d/m/Y H:i')}. Avisale a quien mantiene el sistema.";
        }

        return null;
    }

    /** Ruta del archivo de estado: fuera de las carpetas que se copian. */
    private static function path(): string
    {
        return config('gym.backup_status_path');
    }

    /** @return array<string, string> Estado guardado, o vacío si no hay o no se puede leer. */
    private static function read(): array
    {
        $content = is_file(self::path()) ? file_get_contents(self::path()) : false;

        return $content === false ? [] : (json_decode($content, true) ?: []);
    }

    /** @param  array<string, string>  $changes */
    private static function write(array $changes): void
    {
        file_put_contents(self::path(), json_encode([...self::read(), ...$changes]), LOCK_EX);
    }
}
