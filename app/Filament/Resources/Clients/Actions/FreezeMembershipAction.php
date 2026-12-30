<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Acción "Congelar": pausa una membresía por vacaciones o lesión sin que el socio pierda días ni
 * clases (la lógica está en Membership::freeze()).
 *
 * Se puede montar sobre dos tipos de registro:
 * - Una Membership (fila de la pestaña Membresías): actúa sobre esa membresía.
 * - Un Client (encabezado de la ficha): actúa sobre su membresía vigente.
 */
class FreezeMembershipAction extends Action
{
    /**
     * Nombre interno de la acción (Filament lo usa para identificarla en la página).
     *
     * Postcondiciones:
     * - Devuelve "freezeMembership", así FreezeMembershipAction::make() no necesita nombre.
     *
     * @return string|null Nombre por defecto de la acción.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'freezeMembership';
    }

    /**
     * Configura el botón, el modal y la lógica de la acción.
     *
     * Precondiciones:
     * - La acción se monta sobre un registro Client o Membership.
     * - Hay un usuario logueado en el panel (queda como quien la congeló).
     *
     * Postcondiciones:
     * - El botón solo se muestra si hay una membresía que se pueda congelar (ver
     *   Membership::canBeFrozen()).
     * - El modal pide el día de vuelta (entre mañana y el tope de días) y un motivo opcional.
     * - Al confirmar, la membresía queda Congelada, se muestra una notificación y se avisa a la
     *   página (evento "cliente-actualizado") para que refresque los datos del cliente.
     * - Si no se puede congelar, se muestra el motivo y no se guarda nada.
     */
    protected function setUp(): void
    {
        // Configuración base de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Congelar')
            // Sol: vacaciones (el mismo ícono del estado).
            ->icon(Heroicon::OutlinedSun)
            // Gris: es una gestión ocasional, no compite con el cobro.
            ->color('gray')
            // Sin una membresía para congelar, no se muestra.
            ->hidden(fn (Model $record): bool => self::resolveMembership($record) === null)
            // Título del modal, con el plan de la membresía.
            ->modalHeading(fn (Model $record): string => 'Congelar la membresía ('.self::resolveMembership($record)?->plan->nombre.')')
            // Explica qué pasa al confirmar.
            ->modalDescription('Para vacaciones o lesiones. Mientras esté congelada el socio no puede entrar ni se le cobra la cuota; al volver, el vencimiento se corre los días que haya estado parada y conserva sus clases.')
            // Ícono del modal.
            ->modalIcon(Heroicon::OutlinedSun)
            // Modal angosto: son dos datos.
            ->modalWidth('md')
            // Texto del botón que confirma.
            ->modalSubmitActionLabel('Congelar')
            // Campos del modal.
            ->schema([
                // Día en que vuelve a entrar.
                DatePicker::make('vuelta')
                    // Texto del campo.
                    ->label('Vuelve el')
                    // Aclara qué pasa ese día y el tope.
                    ->helperText(fn (): string => 'Ese día ya puede entrar: se reanuda sola. Hasta '.Membership::maxFreezeDays().' días. Si vuelve antes, tocá Reanudar.')
                    // Como muy pronto, mañana.
                    ->minDate(fn (): Carbon => today()->addDay())
                    // Como muy tarde, el tope configurado.
                    ->maxDate(fn (): Carbon => today()->addDays(Membership::maxFreezeDays()))
                    // No se puede congelar sin fecha.
                    ->required(),
                // Por qué se congela.
                TextInput::make('motivo')
                    // Texto del campo.
                    ->label('Motivo')
                    // Ejemplos, y que se puede dejar vacío.
                    ->placeholder('Opcional: vacaciones, lesión…')
                    // Máximo de caracteres, igual al de la columna.
                    ->maxLength(255),
            ])
            // Lógica al confirmar.
            ->action(function (Model $record, array $data, Component $livewire, Action $action): void {
                // Membresía sobre la que actúa y quién la congela.
                $membership = self::resolveMembership($record);
                $user = auth()->user();

                // Intenta congelarla; el modelo valida el estado y la fecha.
                try {
                    // Otra persona pudo cambiarla mientras el modal estaba abierto.
                    if ($membership === null || ! $user instanceof User) {
                        // Corta con el motivo.
                        throw new InvalidArgumentException('El cliente no tiene una membresía para congelar.');
                    }

                    // La membresía queda Congelada y, si no tiene otra, el cliente también.
                    $freeze = $membership->freeze(Carbon::parse($data['vuelta']), $data['motivo'] ?? null, $user);
                } catch (InvalidArgumentException $exception) {
                    // Muestra el motivo.
                    Notification::make()->title('No se pudo congelar')->body($exception->getMessage())->danger()->send();

                    // Deja el modal abierto, sin guardar nada.
                    $action->halt();
                }

                // Confirma, con el día en que vuelve.
                Notification::make()
                    // Título de la notificación.
                    ->title('Membresía congelada')
                    // Detalle.
                    ->body("Vuelve a entrar el {$freeze->hasta_previsto->format('d/m/Y')}.")
                    // Verde.
                    ->success()
                    // La muestra.
                    ->send();

                // Avisa a la página para que refresque el estado del cliente.
                $livewire->dispatch('cliente-actualizado');
            });
    }

    /**
     * Devuelve la membresía a congelar.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - Sobre una Membership: esa membresía. Sobre un Client: su membresía vigente.
     * - Devuelve null si no hay o si no se puede congelar (ver Membership::canBeFrozen()).
     * - No modifica datos.
     *
     * @param  Model  $record  Cliente o membresía sobre el que se monta la acción.
     * @return Membership|null La membresía a congelar, o null si no corresponde.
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

        // Solo si está vigente hoy.
        return $membership?->canBeFrozen() ? $membership : null;
    }
}
