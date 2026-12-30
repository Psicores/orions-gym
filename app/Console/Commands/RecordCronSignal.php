<?php

namespace App\Console\Commands;

use App\Support\CronSignal;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cron:signal')]
#[Description('Anota que las tareas automáticas están corriendo, para el monitoreo de /up/full')]
class RecordCronSignal extends Command
{
    /**
     * Deja la señal del cron.
     *
     * Corre cada 5 minutos desde el scheduler (routes/console.php). Tiene que ser un comando y no una
     * función de Schedule::call(): así se lanza como un proceso aparte, igual que las tareas de la
     * madrugada, y falla cuando fallan ellas. Correrlo a mano taparía una falla hasta 15 minutos.
     *
     * Postcondiciones:
     * - La hora actual quedó anotada (ver CronSignal::record()) y devuelve el código de éxito.
     * - Si no se pudo escribir, lo dice y devuelve el código de error.
     *
     * @return int Command::SUCCESS o Command::FAILURE.
     */
    public function handle(): int
    {
        // Guarda la hora.
        if (! CronSignal::record()) {
            $this->error('No se pudo guardar la señal del cron.');

            return self::FAILURE;
        }

        // Informa el resultado.
        $this->info('Señal del cron guardada.');

        return self::SUCCESS;
    }
}
