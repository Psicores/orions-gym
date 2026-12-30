<?php

namespace App\Console\Commands;

use App\Enums\MembershipStatusEnum;
use App\Models\Membership;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('memberships:resume-frozen')]
#[Description('Reanuda las membresías congeladas cuya fecha de vuelta ya llegó, corriendo su vencimiento')]
class ResumeFrozenMemberships extends Command
{
    /**
     * Reanuda sola cada membresía congelada en la fecha prevista.
     *
     * Corre todas las madrugadas desde el scheduler (routes/console.php), antes del cierre de
     * ciclos, y también se puede correr a mano con "php artisan memberships:resume-frozen".
     *
     * Precondiciones:
     * - Las migraciones están corridas.
     * - La app está en hora argentina (config/app.php), así "hoy" es el día del gimnasio.
     *
     * Postcondiciones:
     * - Toda membresía Congelada cuya fecha prevista de vuelta es hoy o ya pasó queda reanudada
     *   desde esa fecha prevista (ver Membership::unfreeze()): si el cron no corrió una noche, la
     *   siguiente la corrige sin regalar ni quitar días.
     * - Las que vuelven más adelante no se tocan. Correrlo otra vez no cambia nada más.
     * - Muestra cuántas reanudó y devuelve el código de éxito.
     *
     * @return int Command::SUCCESS.
     */
    public function handle(): int
    {
        // Cantidad de membresías reanudadas.
        $resumed = 0;

        // Congeladas con la vuelta prevista para hoy o antes, de a tandas.
        Membership::query()
            ->where('estado', MembershipStatusEnum::Congelada)
            // Mira el congelamiento abierto, no los viejos.
            ->whereHas('activeFreeze', fn (Builder $query): Builder => $query->whereDate('hasta_previsto', '<=', today()))
            // Recorre por id para no saltear filas mientras se van modificando.
            ->chunkById(100, function (Collection $memberships) use (&$resumed): void {
                foreach ($memberships as $membership) {
                    // Sin usuario: volvió sola.
                    $membership->unfreeze();
                    // Suma una reanudada.
                    $resumed++;
                }
            });

        // Informa el resultado (queda en el log del scheduler o en la terminal).
        $this->info("Membresías reanudadas: {$resumed}.");

        // Termina con éxito.
        return self::SUCCESS;
    }
}
