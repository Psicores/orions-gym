<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Enums\MembershipStatusEnum;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Acción "Reanudar": vuelve a poner en marcha una membresía congelada antes de la fecha prevista y
 * le corre el vencimiento los días que estuvo parada (la lógica está en Membership::unfreeze()).
 *
 * Se monta sobre una Membership (fila) o sobre un Client (encabezado de la ficha).
 */
class UnfreezeMembershipAction extends Action
{
    /**
     * Nombre interno de la acción (Filament lo usa para identificarla en la página).
     *
     * Postcondiciones:
     * - Devuelve "unfreezeMembership", así UnfreezeMembershipAction::make() no necesita nombre.
     *
     * @return string|null Nombre por defecto de la acción.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'unfreezeMembership';
    }

    /**
     * Configura el botón, la confirmación y la lógica de la acción.
     *
     * Precondiciones:
     * - La acción se monta sobre un registro Client o Membership.
     *
     * Postcondiciones:
     * - El botón solo se muestra si hay una membresía Congelada.
     * - Pide confirmación. Al confirmar, la membresía queda Entrenando con el vencimiento corrido,
     *   se muestra cuándo vence ahora y se avisa a la página (evento "cliente-actualizado").
     * - Si ya no está congelada (la reanudó otra persona), se muestra el motivo y no cambia nada.
     */
    protected function setUp(): void
    {
        // Configuración base de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Reanudar')
            // Ícono de "seguir".
            ->icon(Heroicon::OutlinedPlayCircle)
            // Verde: lo deja entrando otra vez.
            ->color('success')
            // Sin una membresía congelada, no se muestra.
            ->hidden(fn (Model $record): bool => self::resolveMembership($record) === null)
            // Pide confirmación antes de aplicar.
            ->requiresConfirmation()
            // Título del modal, con el plan de la membresía.
            ->modalHeading(fn (Model $record): string => 'Reanudar la membresía ('.self::resolveMembership($record)?->plan->nombre.')')
            // Explica qué pasa al confirmar.
            ->modalDescription('El socio puede entrar desde ahora. El vencimiento se corre los días que estuvo congelada y conserva sus clases.')
            // Ícono del modal.
            ->modalIcon(Heroicon::OutlinedPlayCircle)
            // Texto del botón que confirma.
            ->modalSubmitActionLabel('Reanudar')
            // Lógica al confirmar.
            ->action(function (Model $record, Component $livewire): void {
                // Membresía sobre la que actúa y quién la reanuda.
                $membership = self::resolveMembership($record);
                $user = auth()->user();

                // Intenta reanudarla; el modelo valida el estado.
                try {
                    // Otra persona pudo reanudarla mientras el modal estaba abierto.
                    if ($membership === null) {
                        // Corta con el motivo.
                        throw new InvalidArgumentException('La membresía no está congelada.');
                    }

                    // Corre el vencimiento y la deja Entrenando.
                    $membership->unfreeze($user instanceof User ? $user : null);
                } catch (InvalidArgumentException $exception) {
                    // Muestra el motivo.
                    Notification::make()->title('No se pudo reanudar')->body($exception->getMessage())->danger()->send();

                    // No sigue.
                    return;
                }

                // Confirma, con el vencimiento nuevo.
                Notification::make()
                    // Título de la notificación.
                    ->title('Membresía reanudada')
                    // Detalle.
                    ->body("Ahora vence el {$membership->fecha_vencimiento->format('d/m/Y')}.")
                    // Verde.
                    ->success()
                    // La muestra.
                    ->send();

                // Avisa a la página para que refresque el estado del cliente.
                $livewire->dispatch('cliente-actualizado');
            });
    }

    /**
     * Devuelve la membresía a reanudar.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - Sobre una Membership: esa membresía. Sobre un Client: su membresía vigente.
     * - Devuelve null si no hay o si no está Congelada. No modifica datos.
     *
     * @param  Model  $record  Cliente o membresía sobre el que se monta la acción.
     * @return Membership|null La membresía a reanudar, o null si no corresponde.
     */
    private static function resolveMembership(Model $record): ?Membership
    {
        // Membresía candidata según el tipo de registro.
        $membership = match (true) {
            // Fila de la pestaña Membresías.
            $record instanceof Membership => $record,
            // Ficha del cliente: su membresía vigente.
            $record instanceof Client => $record->currentMembership,
            // Cualquier otro registro no aplica.
            default => null,
        };

        // Solo si está congelada.
        return $membership?->estado === MembershipStatusEnum::Congelada ? $membership : null;
    }
}
