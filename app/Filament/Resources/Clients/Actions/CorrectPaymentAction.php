<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Enums\PaymentConceptEnum;
use App\Enums\PaymentMethodEnum;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentCorrectionService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Acción "Corregir" sobre un pago de cuota: para un pago que existió, pero se cargó con otro monto u
 * otro medio. Si no correspondía (otro socio, cobrado dos veces), va "Anular".
 */
class CorrectPaymentAction extends Action
{
    /**
     * Nombre interno de la acción.
     *
     * Postcondiciones:
     * - Devuelve "correctPayment", así CorrectPaymentAction::make() no necesita nombre.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'correctPayment';
    }

    /**
     * Configura el botón, el modal y la corrección.
     *
     * Precondiciones:
     * - La acción se monta sobre un Payment.
     *
     * Postcondiciones:
     * - Solo la ven los administradores, en pagos vigentes (ver PaymentPolicy::void()).
     * - El modal abre con el monto y el medio actuales. Si con el monto nuevo falta algo, pregunta qué
     *   pasa con el resto (ver RemainderFields).
     * - Al confirmar, llama a PaymentCorrectionService::correct(), avisa cuánto queda debiendo y
     *   actualiza la ficha y el historial.
     */
    protected function setUp(): void
    {
        // Mantiene la configuración base de las acciones de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Corregir')
            // Ícono de edición.
            ->icon(Heroicon::OutlinedPencilSquare)
            // Neutro: no quita plata del historial.
            ->color('gray')
            // Solo administradores y en pagos vigentes.
            ->visible(fn (Payment $record): bool => Gate::forUser(Auth::guard('web')->user())->allows('void', $record))
            // Título del modal.
            ->modalHeading('Corregir el pago')
            // Para qué sirve y qué no toca.
            ->modalDescription('Para un monto o un medio mal cargados. El pago original queda anulado a la vista y se reemplaza por uno con la misma fecha y quien lo cobró. No cambia el vencimiento ni los créditos. Si el pago era de otro socio, usá Anular.')
            // Mismo estilo que el resto de las ventanas.
            ->modalIcon(Heroicon::OutlinedPencilSquare)
            ->modalWidth(Width::Medium)
            ->modalFooterActionsAlignment(Alignment::End)
            ->extraModalWindowAttributes(['class' => 'orions-modal'])
            ->modalSubmitActionLabel('Corregir pago')
            // Abre con los datos actuales.
            ->fillForm(fn (Payment $record): array => self::getDefaultFormData($record))
            // Campos del modal.
            ->schema([
                // Monto correcto.
                TextInput::make('monto')
                    ->label('Monto correcto')
                    // Solo números, en pesos y con centavos.
                    ->numeric()
                    ->prefix('$')
                    ->step(0.01)
                    ->minValue(0.01)
                    // Un pago de saldo no puede superar lo que debía.
                    ->maxValue(fn (Payment $record, Get $get): string => $record->concepto === PaymentConceptEnum::Saldo
                        ? (self::getAmountDue($record, $get) ?? '99999999.99')
                        : '99999999.99')
                    ->validationMessages(['max' => 'No puede superar lo que el socio debía.'])
                    // Avisa al servidor al salir del campo, para ver si queda un resto.
                    ->live(onBlur: true)
                    ->required(),
                // Si con el monto correcto falta algo: qué pasa con el resto y cuándo lo paga.
                ...RemainderFields::make(
                    // Lo que habría que pagar para no deber nada (null si no se sabe).
                    total: fn (Payment $record, Get $get): ?string => self::getAmountDue($record, $get),
                    // El resto de un saldo se sigue debiendo.
                    canDiscount: fn (Payment $record): bool => $record->concepto !== PaymentConceptEnum::Saldo,
                ),
                // Medio correcto.
                ToggleButtons::make('metodo_pago')
                    ->label('Medio de pago')
                    ->options(PaymentMethodEnum::class)
                    ->inline()
                    ->required()
                    // Avisa al servidor: el precio puede depender del medio.
                    ->live(),
                // Por qué.
                TextInput::make('motivo')
                    ->label('Motivo')
                    ->placeholder('Ej.: se escribió un cero de más, pagó por transferencia')
                    ->required()
                    ->maxLength(255),
            ])
            // Lógica al confirmar.
            ->action(function (Payment $record, array $data, Action $action, Component $livewire): void {
                // Quién corrige.
                $user = Auth::guard('web')->user();
                // Vuelve a controlar el permiso: ocultar el botón no alcanza.
                abort_unless($user instanceof User && Gate::forUser($user)->allows('void', $record), 403);

                try {
                    // Anula el original y crea el que lo reemplaza.
                    $payment = app(PaymentCorrectionService::class)->correct(
                        $record,
                        $user,
                        $data['motivo'],
                        // Monto como texto, para no perder centavos.
                        (string) $data['monto'],
                        // El campo puede devolver el caso del enum o su valor.
                        self::resolveMethod($data['metodo_pago']) ?? $record->metodo_pago,
                        // Solo llega si queda debiendo.
                        isset($data['saldo_vence']) ? Carbon::parse($data['saldo_vence']) : null,
                    );
                } catch (InvalidArgumentException $exception) {
                    // Por ejemplo, no cambió nada u otra persona lo anuló recién.
                    Notification::make()->warning()->title('No se pudo corregir')->body($exception->getMessage())->send();

                    // Deja el modal abierto para arreglarlo.
                    $action->halt();
                }

                // La membresía como quedó.
                $membership = $payment->membership()->firstOrFail();

                // Confirma con los datos nuevos y lo que debe, si debe algo.
                Notification::make()
                    ->success()
                    ->title('Pago corregido')
                    ->body(self::money($payment->monto).' en '.mb_strtolower($payment->metodo_pago->getLabel()).'.'
                        .($membership->owesBalance() ? ' Queda debiendo '.self::money($membership->saldo_pendiente).", para el {$membership->saldo_vence?->format('d/m/Y')}." : ''))
                    ->send();

                // Actualiza la ficha y el historial.
                $livewire->dispatch('cliente-actualizado');
                $livewire->dispatch('pago-registrado');
            });
    }

    /**
     * Valores con los que abre el modal.
     *
     * Postcondiciones:
     * - El monto y el medio son los del pago.
     * - "resto" es descuento solo si el pago original se había cargado con un descuento.
     * - "saldo_vence" es la fecha ya acordada, o la propuesta si no hay o ya pasó.
     * - No modifica datos.
     *
     * @return array<string, string>
     */
    private static function getDefaultFormData(Payment $payment): array
    {
        // Fecha acordada para el saldo de la membresía.
        $due = $payment->membership?->saldo_vence;
        // Pagó menos que el precio y no quedó debiendo: fue un descuento.
        $discounted = $payment->monto_esperado !== null
            && (float) $payment->monto < (float) $payment->monto_esperado
            && $payment->membresia_antes['saldo_pendiente'] === $payment->membresia_despues['saldo_pendiente'];

        // Devuelve los valores de cada campo.
        return [
            'monto' => $payment->monto,
            'metodo_pago' => $payment->metodo_pago->value,
            'resto' => $discounted ? RemainderFields::DISCOUNT : RemainderFields::OWES,
            'saldo_vence' => $due !== null && ! $due->isBefore(today()) ? $due->toDateString() : RemainderFields::defaultDueDate(),
        ];
    }

    /**
     * Cuánto habría que haber pagado con el medio elegido (ver PaymentCorrectionService::amountDue()).
     */
    private static function getAmountDue(Payment $payment, Get $get): ?string
    {
        // Un pago ya anulado (se acaba de corregir) no se vuelve a calcular.
        if ($payment->isVoided()) {
            return null;
        }

        // Con el medio del formulario o, si está vacío, el del pago.
        return app(PaymentCorrectionService::class)->amountDue($payment, self::resolveMethod($get('metodo_pago')) ?? $payment->metodo_pago);
    }

    /**
     * Convierte lo que devuelve el campo del medio (el caso, su valor o vacío) en el caso del enum.
     */
    private static function resolveMethod(PaymentMethodEnum|string|null $method): ?PaymentMethodEnum
    {
        // Un texto se busca entre los valores del enum.
        return is_string($method) ? PaymentMethodEnum::tryFrom($method) : $method;
    }

    /**
     * Formatea un importe en pesos argentinos.
     */
    private static function money(string $amount): string
    {
        // Por ejemplo "$ 20.000,00".
        return (string) Number::currency((float) $amount, in: 'ARS', locale: 'es_AR');
    }
}
