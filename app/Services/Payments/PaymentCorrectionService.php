<?php

namespace App\Services\Payments;

use App\Enums\PaymentConceptEnum;
use App\Enums\PaymentMethodEnum;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use App\Services\Kiosk\SaleQuote;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Anula y corrige pagos de cuotas mal cargados. Ningún pago se borra: el equivocado queda anulado,
 * con quién, cuándo y por qué, y deja de sumar.
 *
 * - Anular: el pago no correspondía (otro socio, cobrado dos veces). Deshace lo que cambió en la
 *   membresía, si todavía se puede.
 * - Corregir: el pago existió pero se cargó mal el monto o el medio. Lo reemplaza por otro con la
 *   misma fecha y el mismo cobrador, y ajusta el saldo; no toca fechas, estado ni créditos.
 */
class PaymentCorrectionService
{
    /**
     * Anula un pago.
     *
     * Precondiciones:
     * - $user es la cuenta que anula (el permiso lo controla quien llama; ver PaymentPolicy::void()).
     * - $motivo no está vacío.
     *
     * Postcondiciones:
     * - El pago queda anulado con quién, cuándo y el motivo: no suma en Ingresos ni en los totales,
     *   no cuenta como último pago ni renueva la membresía a la madrugada. No se puede deshacer.
     * - Si blockReason() es null, la membresía y el cliente vuelven a como estaban antes del pago,
     *   solo en lo que ese pago cambió. Si no, quedan igual, para revisarlos a mano.
     * - Todo se guarda junto: si algo falla, no cambia nada.
     *
     * @param  Payment  $payment  Pago a anular; queda actualizado.
     * @param  User  $user  Quién lo anula.
     * @param  string  $motivo  Por qué.
     * @return string|null Por qué no se pudo deshacer el efecto en la membresía, o null si se deshizo.
     *
     * @throws InvalidArgumentException Si ya estaba anulado o falta el motivo.
     */
    public function void(Payment $payment, User $user, string $motivo): ?string
    {
        // Pago y membresía, o todo o nada.
        return DB::transaction(function () use ($payment, $user, $motivo): ?string {
            // Los bloquea: dos anulaciones a la vez no deshacen el pago dos veces.
            $membership = $this->lock($payment);
            // Se decide antes de marcarlo.
            $blocked = $this->blockReason($payment);

            // Lo marca como anulado.
            $this->markVoided($payment, $user, $motivo);

            // Si se puede, deshace lo que cambió.
            if ($blocked === null) {
                // Vuelve la membresía y el cliente a como estaban.
                $this->undo($payment, $membership);
            }

            // Informa si hay algo para revisar a mano.
            return $blocked;
        });
    }

    /**
     * Corrige el monto o el medio de un pago: anula el original y crea el que lo reemplaza.
     *
     * Precondiciones:
     * - $user es la cuenta que corrige (el permiso lo controla quien llama; ver PaymentPolicy::void()).
     * - $monto es un número mayor a 0 con hasta 2 decimales.
     *
     * Postcondiciones:
     * - El original queda anulado, igual que en void().
     * - Se creó y devolvió un pago con el monto y el medio nuevos y corrige_payment_id = el original.
     *   Conserva la membresía, la fecha, el concepto y quién cobró: Ingresos cambia en el día del
     *   cobro, no en el de la corrección.
     * - El estado, las fechas y los créditos de la membresía no cambian.
     * - El saldo se ajusta a lo que falta con el monto nuevo (ver amountDue()): si $saldoVence no es
     *   null queda debiendo para esa fecha; si es null, lo que falta de una cuota es un descuento.
     *   En un pago de saldo, lo que falta siempre se sigue debiendo.
     * - El pago nuevo se puede volver a corregir o anular.
     * - Si alguna precondición no se cumple, lanza la excepción y no guarda nada.
     *
     * @param  Payment  $payment  Pago mal cargado; queda actualizado.
     * @param  User  $user  Quién corrige.
     * @param  string  $motivo  Por qué.
     * @param  string  $monto  Monto correcto.
     * @param  PaymentMethodEnum  $metodoPago  Medio correcto.
     * @param  CarbonInterface|null  $saldoVence  Fecha para pagar lo que falta.
     * @return Payment El pago que lo reemplaza.
     *
     * @throws InvalidArgumentException Si ya estaba anulado, falta el motivo, no cambia nada, el monto no es válido o supera lo que debía.
     */
    public function correct(Payment $payment, User $user, string $motivo, string $monto, PaymentMethodEnum $metodoPago, ?CarbonInterface $saldoVence = null): Payment
    {
        // Evita montos vacíos, cero, negativos o que no sean números.
        if (! is_numeric($monto) || SaleQuote::toCents($monto) <= 0) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('El monto debe ser mayor a cero.');
        }

        // Pagos y saldo, o todo o nada.
        return DB::transaction(function () use ($payment, $user, $motivo, $monto, $metodoPago, $saldoVence): Payment {
            // Bloquea y relee el pago y su membresía.
            $membership = $this->lock($payment);

            // Una corrección que deja todo igual es un error de quien la carga.
            if (SaleQuote::toCents($monto) === SaleQuote::toCents($payment->monto) && $metodoPago === $payment->metodo_pago) {
                // Corta sin guardar nada.
                throw new InvalidArgumentException('No cambiaste ni el monto ni el medio de pago.');
            }

            // Saldo que tiene que quedar y cuánto de eso es por este pago.
            [$balance, $delta] = $this->correctedBalance($payment, $membership, $monto, $metodoPago, $saldoVence !== null);
            // Precio que se tomó como referencia, por si se vuelve a corregir.
            $expected = $this->expectedCents($payment, $membership, $metodoPago);

            // El original queda anulado, a la vista.
            $this->markVoided($payment, $user, $motivo);

            // Solo si cambia lo que debe.
            if ($balance !== SaleQuote::toCents($membership->saldo_pendiente)) {
                // Ajusta el saldo; en 0, el modelo borra la fecha.
                $membership->update([
                    // Lo que falta con el monto correcto.
                    'saldo_pendiente' => SaleQuote::toAmount($balance),
                    // La fecha nueva o, si no se acordó otra, la que ya tenía (o tenía antes de este pago).
                    'saldo_vence' => $saldoVence?->toDateString() ?? $membership->saldo_vence?->toDateString() ?? $payment->membresia_antes['saldo_vence'] ?? null,
                ]);
            }

            // Lo que cambió el original, con el saldo del monto nuevo: así el reemplazo también se puede anular.
            $after = $payment->membresia_despues;
            // Los pagos viejos no tienen ese registro.
            if ($after !== null) {
                // Saldo de antes más lo que dejó (o descontó) el pago corregido.
                $after['saldo_pendiente'] = SaleQuote::toAmount(SaleQuote::toCents($payment->membresia_antes['saldo_pendiente']) + $delta);
                // Fecha acordada vigente.
                $after['saldo_vence'] = $membership->saldo_vence?->toDateString();
            }

            // Crea el reemplazo.
            return Payment::query()->create([
                // Mismo cliente.
                'client_id' => $payment->client_id,
                // Misma membresía.
                'membership_id' => $payment->membership_id,
                // Monto correcto.
                'monto' => $monto,
                // Precio de referencia (solo en cuotas que abrieron un mes).
                'monto_esperado' => $expected === null ? null : SaleQuote::toAmount($expected),
                // Cuota o saldo, como el original.
                'concepto' => $payment->concepto,
                // Medio correcto.
                'metodo_pago' => $metodoPago,
                // La plata entró ese día.
                'fecha_pago' => $payment->fecha_pago,
                // Y la cobró esa persona.
                'registrado_por_user_id' => $payment->registrado_por_user_id,
                // Cómo estaba la membresía antes del cobro.
                'membresia_antes' => $payment->membresia_antes,
                // Y cómo quedó.
                'membresia_despues' => $after,
                // De qué pago es la corrección.
                'corrige_payment_id' => $payment->getKey(),
            ]);
        });
    }

    /**
     * Dice por qué no se puede deshacer lo que un pago cambió en la membresía, si no se puede.
     *
     * Precondiciones:
     * - El pago existe en la base.
     *
     * Postcondiciones:
     * - Devuelve null si anular el pago deja la membresía como estaba: nada de lo que cambió se
     *   volvió a modificar y, si renovó el mes, el socio no entró desde entonces.
     * - Si no, devuelve el motivo, listo para mostrar.
     * - No modifica datos.
     */
    public function blockReason(Payment $payment): ?string
    {
        // Pagos cargados antes de que se guardara qué cambió cada uno.
        if ($payment->membresia_antes === null || $payment->membresia_despues === null) {
            // No hay con qué comparar.
            return 'Es un pago anterior a esta función y no quedó guardado qué cambió en la membresía.';
        }

        // La membresía como está ahora.
        $membership = $payment->membership()->firstOrFail();
        $now = $membership->paymentSnapshot();
        // Lo que cambió este pago (el saldo y el cliente se tratan aparte).
        $changed = $this->changedFields($payment);

        // Renovó el mes: si ya lo usó, volver atrás borraría un mes con ingresos.
        if (array_key_exists('fecha_inicio', $changed) || array_key_exists('estado', $changed)) {
            // Ingresos desde el cobro.
            $visits = $membership->attendances()->where('fecha_hora', '>=', $payment->fecha_pago)->count();

            // Vino al menos una vez.
            if ($visits > 0) {
                // Dice cuántas.
                return $visits === 1 ? 'El socio ya entró una vez con este pago.' : "El socio ya entró {$visits} veces con este pago.";
            }
        }

        // Cada dato que cambió tiene que seguir como lo dejó el pago.
        foreach (array_keys($changed) as $field) {
            // Otro pago, la madrugada o una edición lo movió después.
            if ($now[$field] !== $payment->membresia_despues[$field]) {
                // No se sabe qué valor corresponde.
                return 'La membresía cambió después de este pago. Si hay pagos posteriores mal cargados, anulá primero el último.';
            }
        }

        // El saldo que dejó no se puede sacar si ya lo pagó, entero o en parte.
        if (SaleQuote::toCents($membership->saldo_pendiente) < $this->balanceDelta($payment)) {
            // Hay un pago de saldo posterior.
            return 'El socio ya pagó parte del saldo que dejó este pago. Si ese pago también está mal, anulalo primero.';
        }

        // Se puede deshacer.
        return null;
    }

    /**
     * Cuánto tendría que haber pagado para no quedar debiendo nada, al corregir un pago.
     *
     * Precondiciones:
     * - El pago existe en la base y no está anulado.
     *
     * Postcondiciones:
     * - Pago de saldo: lo que debe ahora más lo que se había anotado en este pago.
     * - Cuota que abrió un mes: el precio que se le tomó, menos lo que ya pagó del saldo que dejó. Si
     *   cambia el medio, el menor entre ese precio y el del plan para el medio nuevo: corregir el
     *   medio no le genera una deuda.
     * - Otras cuotas (pagos viejos, o un segundo pago del mismo mes): null, no se sabe.
     * - No modifica datos.
     */
    public function amountDue(Payment $payment, PaymentMethodEnum $metodoPago): ?string
    {
        // Lo calcula con la membresía como está ahora.
        $cents = $this->dueCents($payment, $payment->membership()->firstOrFail(), $metodoPago);

        // En pesos, o null si no se sabe.
        return $cents === null ? null : SaleQuote::toAmount($cents);
    }

    /**
     * Bloquea y relee el pago y su membresía dentro de la transacción.
     *
     * @throws InvalidArgumentException Si el pago ya estaba anulado.
     */
    private function lock(Payment $payment): Membership
    {
        // Bloquea la fila del pago.
        Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
        // Y lo relee, por si alguien lo anuló recién.
        $payment->refresh();

        // Una sola vez.
        if ($payment->isVoided()) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('Este pago ya estaba anulado.');
        }

        // Bloquea y devuelve la membresía.
        return Membership::query()->whereKey($payment->membership_id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Marca el pago como anulado.
     *
     * @throws InvalidArgumentException Si falta el motivo.
     */
    private function markVoided(Payment $payment, User $user, string $motivo): void
    {
        // Sin espacios de más.
        $motivo = trim($motivo);

        // Sin motivo no se anula.
        if ($motivo === '') {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('Escribí el motivo.');
        }

        // Guarda quién, cuándo y por qué.
        $payment->update([
            'anulado_at' => now(),
            'anulado_por_user_id' => $user->getKey(),
            'motivo_anulacion' => mb_substr($motivo, 0, 255),
        ]);
    }

    /**
     * Deshace en la membresía y en el cliente lo que cambió el pago.
     *
     * Precondiciones:
     * - blockReason() devolvió null para este pago.
     */
    private function undo(Payment $payment, Membership $membership): void
    {
        // Cómo estaba todo antes del cobro.
        $before = $payment->membresia_antes;
        // Lo que queda debiendo sin este pago: saca lo que dejó, o devuelve lo que había descontado.
        $balance = SaleQuote::toCents($membership->saldo_pendiente) - $this->balanceDelta($payment);

        // Solo los datos que cambió este pago, y el saldo.
        $membership->update([
            ...$this->changedFields($payment),
            'saldo_pendiente' => SaleQuote::toAmount($balance),
            // Si la fecha es la que dejó este pago (o ya no hay), vuelve la anterior.
            'saldo_vence' => in_array($membership->saldo_vence?->toDateString(), [null, $payment->membresia_despues['saldo_vence']], true)
                ? $before['saldo_vence']
                : $membership->saldo_vence->toDateString(),
        ]);

        // El cliente, aunque esté dado de baja.
        $client = Client::withTrashed()->findOrFail($payment->client_id);
        // Si nadie le cambió el estado después, vuelve al que tenía.
        if ($client->estado->value === $payment->membresia_despues['cliente_estado']) {
            // Por ejemplo, de Entrenando a En pausa.
            $client->update(['estado' => $before['cliente_estado']]);
        }
    }

    /**
     * Datos de la membresía que cambió el pago, con el valor que tenían antes.
     *
     * Postcondiciones:
     * - No incluye el saldo (se ajusta por diferencia) ni el estado del cliente. No modifica datos.
     *
     * @return array<string, mixed>
     */
    private function changedFields(Payment $payment): array
    {
        // Valores de antes que son distintos a los de después.
        return array_filter(
            array_diff_key($payment->membresia_antes, array_flip(['saldo_pendiente', 'saldo_vence', 'cliente_estado'])),
            fn (mixed $value, string $field): bool => $value !== $payment->membresia_despues[$field],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Cuánto cambió el saldo por este pago, en centavos: positivo si dejó una deuda, negativo si la
     * pagó, 0 si no la tocó o si es un pago viejo sin registro.
     */
    private function balanceDelta(Payment $payment): int
    {
        // Sin registro no se sabe: no se toca el saldo.
        if ($payment->membresia_antes === null || $payment->membresia_despues === null) {
            return 0;
        }

        // Después menos antes.
        return SaleQuote::toCents($payment->membresia_despues['saldo_pendiente']) - SaleQuote::toCents($payment->membresia_antes['saldo_pendiente']);
    }

    /**
     * Precio de referencia de una cuota que abrió un mes, en centavos (ver amountDue()); null en el resto.
     */
    private function expectedCents(Payment $payment, Membership $membership, PaymentMethodEnum $metodoPago): ?int
    {
        // Pago de saldo, pago viejo o segundo pago del mismo mes.
        if ($payment->monto_esperado === null) {
            return null;
        }

        // El precio que se le tomó al cobrar.
        $expected = SaleQuote::toCents($payment->monto_esperado);

        // Con otro medio, el más barato de los dos: no le genera una deuda.
        return $metodoPago === $payment->metodo_pago
            ? $expected
            : min($expected, SaleQuote::toCents($membership->plan->priceFor($metodoPago)));
    }

    /**
     * Lo mismo que amountDue(), en centavos y con la membresía ya leída.
     */
    private function dueCents(Payment $payment, Membership $membership, PaymentMethodEnum $metodoPago): ?int
    {
        // Lo que debe ahora.
        $owed = SaleQuote::toCents($membership->saldo_pendiente);

        // Saldo: lo que debía cuando pagó.
        if ($payment->concepto === PaymentConceptEnum::Saldo) {
            return $owed + SaleQuote::toCents($payment->monto);
        }

        // Precio de la cuota (null si no se sabe).
        $expected = $this->expectedCents($payment, $membership, $metodoPago);

        // Menos lo que ya pagó del saldo que dejó este pago.
        return $expected === null ? null : $expected + min(0, $owed - $this->balanceDelta($payment));
    }

    /**
     * Calcula el saldo que tiene que quedar después de corregir un pago.
     *
     * Postcondiciones:
     * - Devuelve [saldo de la membresía, parte de ese cambio que corresponde a este pago], en centavos.
     * - No modifica datos.
     *
     * @return array{0: int, 1: int}
     *
     * @throws InvalidArgumentException Si el monto supera lo que debía.
     */
    private function correctedBalance(Payment $payment, Membership $membership, string $monto, PaymentMethodEnum $metodoPago, bool $owes): array
    {
        // Lo que debe ahora, y lo que debería sin este pago (negativo si ya pagó parte del saldo que dejó).
        $current = SaleQuote::toCents($membership->saldo_pendiente);
        $without = $current - $this->balanceDelta($payment);
        // Lo que correspondía pagar.
        $due = $this->dueCents($payment, $membership, $metodoPago);

        // No se sabe cuánto correspondía: el saldo queda como está.
        if ($due === null) {
            return [$current, $this->balanceDelta($payment)];
        }

        // Lo que falta con el monto correcto (negativo si sobra).
        $missing = $due - SaleQuote::toCents($monto);
        $isBalance = $payment->concepto === PaymentConceptEnum::Saldo;

        // Pagó más de lo que debía: hay otro pago mal cargado, o incluye otro mes.
        if ($missing < 0 && ($isBalance || $without < 0)) {
            throw new InvalidArgumentException($isBalance
                ? 'El monto no puede superar lo que el socio debía.'
                : 'Con ese monto el socio pagó de más, porque ya pagó parte del saldo. Anulá primero el pago del saldo.');
        }

        // Saldo de un pago de saldo: lo que falta. De una cuota: lo que debía de otros meses más, si queda debiendo, lo que falta.
        $balance = $isBalance ? $missing : max(0, $without) + ($owes ? max(0, $missing) : 0);

        // El total y lo que aporta este pago.
        return [$balance, $balance - $without];
    }
}
