<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
|--------------------------------------------------------------------------
| Copias de seguridad
|--------------------------------------------------------------------------
|
| Todas las noches (routes/console.php) se guarda la base y los archivos
| subidos en un ZIP cifrado, en Google Drive. Cómo activarlas y cómo
| restaurar una: "Copias de seguridad" en el README.
|
| La APP_KEY no va en la copia: hay que guardarla aparte. Sin ella no se
| pueden leer las observaciones de salud de los socios.
|
*/

// Carpeta de Google Drive donde quedan las copias.
$name = env('BACKUP_NAME', 'Backup '.env('GYM_NAME', 'gimnasio'));
// Disco de destino (config/filesystems.php).
$disk = env('BACKUP_DISK', 'google');

return [
    'backup' => [
        'name' => $name,

        'source' => [
            'files' => [
                // El código está en GitHub: se copian solo los archivos que se suben desde el sistema.
                'include' => [
                    // Fotos y certificados de los socios.
                    storage_path('app/private'),
                    // Imágenes y videos del sitio, los anuncios y los productos.
                    storage_path('app/public'),
                ],
                // Archivos a medio subir.
                'exclude' => [storage_path('app/private/livewire-tmp')],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => storage_path('app'),
            ],
            'databases' => [env('DB_CONNECTION', 'mysql')],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',
            'disks' => [$disk],
            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // Contraseña del ZIP. Sin ella no se hacen copias (ver BackupStatus::isConfigured()).
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        // AES-256.
        'encryption' => 'default',
        'verify_backup' => false,
        'tries' => 1,
        'retry_delay' => 0,
    ],

    // El resultado no se manda por email: queda en BackupStatus y se avisa en el Escritorio.
    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => [],
            UnhealthyBackupWasFoundNotification::class => [],
            CleanupHasFailedNotification::class => [],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],
        'notifiable' => Notifiable::class,
        // El paquete exige estos datos aunque no se usen.
        'mail' => [
            'to' => 'your@example.com',
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'Example'),
            ],
        ],
        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    // Lo que revisa "php artisan backup:list".
    'monitor_backups' => [
        [
            'name' => $name,
            'disks' => [$disk],
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    // Cuánto se conservan: 7 días todas, después una por día, por semana y por mes (unos 7 meses).
    'cleanup' => [
        'strategy' => DefaultStrategy::class,
        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 30,
            'keep_weekly_backups_for_weeks' => 8,
            'keep_monthly_backups_for_months' => 4,
            'keep_yearly_backups_for_years' => 0,
            // Tope de espacio: si se pasa, borra las más viejas.
            'delete_oldest_backups_when_using_more_megabytes_than' => 2000,
        ],
        'tries' => 1,
        'retry_delay' => 0,
    ],
];
