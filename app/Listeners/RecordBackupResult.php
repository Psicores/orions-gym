<?php

namespace App\Listeners;

use App\Support\BackupStatus;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;

/**
 * Anota cómo salió cada copia de seguridad, para el aviso del Escritorio (ver BackupStatus). El
 * detalle de un error queda en el log. Laravel la conecta sola por el tipo de cada evento.
 */
class RecordBackupResult
{
    public function handleSucceeded(BackupWasSuccessful $event): void
    {
        BackupStatus::recordSuccess();
    }

    public function handleFailed(BackupHasFailed|CleanupHasFailed $event): void
    {
        BackupStatus::recordFailure();
        Log::error('Falló la copia de seguridad', ['error' => $event->exception->getMessage()]);
    }
}
