<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentCorrectionService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Acción "Anular" sobre un pago de cuota: para un pago que no correspondía (otro socio, cobrado dos
 * veces). Si el pago existió pero se cargó mal el monto o el medio, va "Corregir".
 */
class VoidPaymentAction extends Action
{
    /**
     * Nombre interno de la acción.
     *
     * Postcondiciones:
     * - Devuelve "voidPayment", así VoidPaymentAction::make() no necesita nombre.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'voidPayment';
    }

    /**
     * Configura el botón, el modal y la anulación.
     *
     * Precondiciones:
     * - La acción se monta sobre un Payment.
     *
     * Postcondiciones:
     * - Solo la ven los administradores, en pagos vigentes (ver PaymentPolicy::void()).
     * - Antes de confirmar, el modal dice si la membresía va a volver a como estaba o por qué no.
     * - Al confirmar, llama a PaymentCorrectionService::void(), avisa el resultado y actualiza la
     *   ficha y el historial. Si algo quedó para revisar a mano, el aviso no se cierra solo.
     */
    protected function setUp(): void
    {
        // Mantiene la configuración base de las acciones de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Anular')
            // Ícono de volver atrás.
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            // Ámbar, nunca rojo.
            ->color('warning')
            // Solo administradores y en pagos vigentes.
            ->visible(fn (Payment $record): bool => Gate::forUser(Auth::guard('web')->user())->allows('void', $record))
            // Título del modal.
            ->modalHeading('Anular el pago')
            // Qué va a pasar con la membresía, antes de confirmar.
            ->modalDescription(function (Payment $record): string {
                // Por qué no se puede deshacer (null si se puede).
                $blocked = app(PaymentCorrectionService::class)->blockReason($record);

                // Explica el resultado y recuerda devolver la plata.
                return ($blocked === null
                    ? 'El pago deja de sumar y la membresía vuelve a como estaba antes de cobrarlo.'
                    : "El pago deja de sumar, pero la membresía no cambia: vas a tener que revisarla a mano. {$blocked}")
                    .' Si recibiste la plata, acordate de devolverla. No se puede deshacer.';
            })
            // Mismo estilo que la anulación de ventas del kiosco.
            ->modalIcon(Heroicon::OutlinedArrowUturnLeft)
            ->modalWidth(Width::Medium)
            ->modalFooterActionsAlignment(Alignment::End)
            ->extraModalWindowAttributes(['class' => 'orions-modal'])
            ->modalSubmitActionLabel('Anular pago')
            // Campos del modal.
            ->schema([
                // Por qué.
                TextInput::make('motivo')
                    ->label('Motivo')
                    ->placeholder('Ej.: se cobró dos veces, era de otro socio')
                    ->required()
                    ->maxLength(255),
            ])
            // Lógica al confirmar.
            ->action(function (Payment $record, array $data, Component $livewire): void {
                // Quién anula.
                $user = Auth::guard('web')->user();
                // Vuelve a controlar el permiso: ocultar el botón no alcanza.
                abort_unless($user instanceof User && Gate::forUser($user)->allows('void', $record), 403);

                try {
                    // Anula y, si se puede, deshace lo que cambió.
                    $blocked = app(PaymentCorrectionService::class)->void($record, $user, $data['motivo']);
                } catch (InvalidArgumentException $exception) {
                    // Por ejemplo, otra persona lo anuló recién.
                    Notification::make()->warning()->title('No se pudo anular')->body($exception->getMessage())->send();

                    // Sale sin cambios.
                    return;
                }

                // La membresía como quedó.
                $membership = $record->membership()->firstOrFail();
                // Lo que falta revisar a mano, si algo.
                $pending = match (true) {
                    // No se pudo deshacer.
                    $blocked !== null => "{$blocked} Revisá el vencimiento, los créditos, el estado y el saldo de la membresía.",
                    // Se deshizo, pero la membresía se había creado junto con este pago.
                    $membership->estado->allowsGymAccess() && ! $membership->payments()->active()->exists() => 'La membresía quedó habilitada y sin ningún pago. Si no corresponde, pasala a Vencida.',
                    // Todo listo.
                    default => null,
                };

                // Avisa el resultado.
                $notification = Notification::make()->title('Pago anulado');
                if ($pending === null) {
                    // Nada más que hacer.
                    $notification->success()->body('La membresía volvió a como estaba antes del cobro.');
                } else {
                    // Queda a la vista hasta que lo cierren.
                    $notification->warning()->body($pending)->persistent();
                }
                $notification->send();

                // Actualiza la ficha y el historial.
                $livewire->dispatch('cliente-actualizado');
                $livewire->dispatch('pago-registrado');
            });
    }
}
