<?php

use App\Support\BackupStatus;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Piloto automático de la madrugada (hora argentina, la zona de la app). Para que corra en el
// servidor hace falta la entrada de cron que ejecuta "php artisan schedule:run" (ver README).

// Cada 5 minutos — Señal del cron: anota la hora para que /up/full sepa que las tareas corren. Es un comando a
// propósito: una función de Schedule::call() andaría aunque proc_open esté bloqueada y las demás fallen.
Schedule::command('cron:signal')
    // Más seguido de lo que consulta el monitoreo no hace falta.
    ->everyFiveMinutes();

// 00:55 — Vuelta de los congelados: reanuda las membresías cuya fecha prevista ya llegó. Va antes del
// cierre de ciclos: primero se corre el vencimiento y recién después se mira si venció.
Schedule::command('memberships:resume-frozen')
    // Todos los días a las 00:55.
    ->dailyAt('00:55')
    // Si el servidor corre varios schedulers a la vez, que no se pise consigo mismo.
    ->withoutOverlapping();

// 01:00 — Cierre de ciclos: pasa a En pausa las membresías Entrenando cuya fecha ya pasó.
Schedule::command('memberships:update-completed-cycles')
    // Todos los días a la 01:00.
    ->dailyAt('01:00')
    // Si el servidor corre varios schedulers a la vez, que no se pise consigo mismo.
    ->withoutOverlapping();

// 01:05 — Recarga mensual: inicia los meses pagados por adelantado (reinicia sus créditos) y el mes
// nuevo en las membresías pagadas que quedaron sin renovar.
Schedule::command('memberships:renew-credits')
    // Todos los días a la 01:05, después del cierre de ciclos.
    ->dailyAt('01:05')
    // Si el servidor corre varios schedulers a la vez, que no se pise consigo mismo.
    ->withoutOverlapping();

// Copias de seguridad en Google Drive (config/backup.php): primero borra las viejas y después hace la
// del día. Solo en producción y con las credenciales cargadas; si faltan, lo avisa el Escritorio.
Schedule::command('backup:clean')
    ->dailyAt('02:00')
    ->environments('production')
    ->when(fn (): bool => BackupStatus::isConfigured())
    ->before(fn () => BackupStatus::ensureFolders());

Schedule::command('backup:run')
    ->dailyAt('02:30')
    ->environments('production')
    ->when(fn (): bool => BackupStatus::isConfigured())
    ->before(fn () => BackupStatus::ensureFolders())
    // Si una se cuelga, a la hora deja correr otra.
    ->withoutOverlapping(60);
