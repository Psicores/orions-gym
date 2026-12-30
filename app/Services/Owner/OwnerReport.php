<?php

namespace App\Services\Owner;

use App\Enums\MembershipStatusEnum;
use App\Enums\PaymentConceptEnum;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Payment;
use App\Services\Kiosk\SaleQuote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo que el tablero del dueño muestra además del movimiento de socios (ver MemberMovement): cuánto
 * se puede cobrar el mes que viene, qué planes se venden y a qué hora hay más gente.
 */
class OwnerReport
{
    /**
     * Cuotas y saldos que se pueden cobrar el mes que viene.
     *
     * Precondiciones:
     * - Ninguna. Se calcula siempre desde hoy.
     *
     * Postcondiciones:
     * - members: socios a los que les toca pagar una cuota el mes que viene. Cada socio cuenta una
     *   vez, con la membresía que vence más tarde. Entra el que vence hasta fin del mes que viene
     *   (si vence antes, paga este mes y le vuelve a tocar); no entra el que ya pagó más allá, el
     *   que es baja, ni el que tiene la membresía cerrada o la ficha dada de baja.
     * - Una congelada se toma con el vencimiento que va a tener si vuelve el día previsto.
     * - fees: esas cuotas al precio de hoy de cada plan, según el medio con el que pagó la última vez
     *   (precio de lista si nunca pagó), en centavos.
     * - balances: saldos acordados para el mes que viene, en centavos.
     * - No incluye el kiosco ni socios nuevos. No modifica datos.
     *
     * @return array{members: int, fees: int, balances: int}
     */
    public function expectedNextMonth(): array
    {
        // Primer y último día del mes que viene.
        $start = CarbonImmutable::today()->startOfMonth()->addMonth();
        $end = $start->endOfMonth();
        // Los que vencieron este día o antes ya son baja.
        $lostSince = CarbonImmutable::today()->subDays(MembershipTerm::GRACE_DAYS);

        // Membresías abiertas de socios que no están dados de baja.
        $memberships = Membership::query()
            ->where('estado', '!=', MembershipStatusEnum::Vencida)
            ->whereIn('client_id', Client::query()->select('id'))
            ->with(['plan', 'activeFreeze', 'client.latestPayment'])
            ->get();

        // Las que toca cobrar: la que vence más tarde de cada socio, si cae en el rango.
        $due = $memberships
            ->sortByDesc(fn (Membership $membership): int => $this->projectedDueDate($membership)->getTimestamp())
            ->unique('client_id')
            ->filter(fn (Membership $membership): bool => $this->projectedDueDate($membership)->lessThanOrEqualTo($end)
                && $this->projectedDueDate($membership)->greaterThan($lostSince));

        return [
            'members' => $due->count(),
            // Precio de cada plan con el medio que suele usar.
            'fees' => $due->sum(fn (Membership $membership): int => SaleQuote::toCents(
                $membership->plan->priceFor($membership->client->latestPayment?->metodo_pago),
            )),
            // Partes de cuotas que quedaron en pagar ese mes.
            'balances' => $memberships
                ->filter(fn (Membership $membership): bool => $membership->owesBalance()
                    && $membership->saldo_vence !== null
                    && $membership->saldo_vence->betweenIncluded($start, $end))
                ->sum(fn (Membership $membership): int => SaleQuote::toCents($membership->saldo_pendiente)),
        ];
    }

    /**
     * Cuántos meses se vendieron de cada plan entre dos días, inclusive.
     *
     * Precondiciones:
     * - $from no es posterior a $to.
     *
     * Postcondiciones:
     * - Cuenta las cuotas vigentes que abrieron un mes; no los saldos ni los pagos que completan un mes
     *   ya empezado.
     * - Devuelve plan => cantidad, del más vendido al menos vendido. Un plan sin ventas no aparece.
     * - Usa el plan que la membresía tiene hoy. No modifica datos.
     *
     * @return array<string, int>
     */
    public function plansSold(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Payment::query()->active()
            ->where('concepto', PaymentConceptEnum::Cuota)
            ->whereBetween('fecha_pago', [$from->startOfDay(), $to->endOfDay()])
            // Abrió un mes; los pagos viejos no lo guardaron y se toman como un mes.
            ->where(fn (Builder $query): Builder => $query->whereNotNull('monto_esperado')->orWhereNull('membresia_antes'))
            ->with('membership.plan')
            ->get()
            // Cantidad por nombre de plan.
            ->countBy(fn (Payment $payment): string => $payment->membership->plan->nombre)
            // Primero el más vendido; si empatan, por nombre.
            ->sortKeys()->sortDesc()
            ->all();
    }

    /**
     * Cuánta gente entra en cada hora de cada día de la semana, en promedio.
     *
     * Precondiciones:
     * - $from no es posterior a $to.
     *
     * Postcondiciones:
     * - visits: entradas registradas con el QR en el período.
     * - average[hora][día]: entradas de esa hora divididas por la cantidad de veces que hubo ese día
     *   (1 lunes … 7 domingo), porque un mes puede tener cinco lunes y cuatro martes. Las horas van de
     *   la primera a la última con entradas, sin saltear ninguna. Vacío si no hubo entradas.
     * - Los días anteriores a la primera entrada del gimnasio y los que todavía no llegaron no
     *   se cuentan.
     * - peak: la celda más alta, o null si no hubo entradas. No modifica datos.
     *
     * @return array{visits: int, average: array<int, array<int, float>>, peak: array{hour: int, day: int, average: float}|null}
     */
    public function peakHours(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Momento de cada entrada.
        $visits = Attendance::query()
            ->whereBetween('fecha_hora', [$from->startOfDay(), $to->endOfDay()])
            ->toBase()->pluck('fecha_hora')
            ->map(fn (string $moment): CarbonImmutable => CarbonImmutable::parse($moment));

        // Sin entradas no hay nada que promediar.
        if ($visits->isEmpty()) {
            return ['visits' => 0, 'average' => [], 'peak' => null];
        }

        // Desde que el gimnasio empezó a registrar y hasta hoy.
        $first = CarbonImmutable::parse(Attendance::query()->toBase()->min('fecha_hora'))->startOfDay()->max($from->startOfDay());
        $last = $to->startOfDay()->min(CarbonImmutable::today());

        // Cuántos lunes, martes… hubo.
        $days = array_fill(1, 7, 0);
        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $days[$day->dayOfWeekIso]++;
        }

        // Una fila por hora, con los siete días en cero.
        $average = [];
        for ($hour = $visits->min->hour; $hour <= $visits->max->hour; $hour++) {
            $average[$hour] = array_fill(1, 7, 0.0);
        }

        // Cada entrada suma su parte del promedio.
        foreach ($visits as $visit) {
            $average[$visit->hour][$visit->dayOfWeekIso] += 1 / max(1, $days[$visit->dayOfWeekIso]);
        }

        // La celda con más gente; si empatan, la primera.
        $peak = null;
        foreach ($average as $hour => $row) {
            foreach ($row as $day => $value) {
                if ($peak === null || $value > $peak['average'] + 0.0001) {
                    $peak = ['hour' => $hour, 'day' => $day, 'average' => $value];
                }
            }
        }

        return ['visits' => $visits->count(), 'average' => $average, 'peak' => $peak];
    }

    /**
     * Cuándo vence la membresía, contando los días de un congelamiento sin terminar.
     *
     * Postcondiciones:
     * - Si no está congelada, su vencimiento. Si lo está, el que va a tener si vuelve el día previsto.
     */
    private function projectedDueDate(Membership $membership): CarbonImmutable
    {
        $due = $membership->fecha_vencimiento->toImmutable()->startOfDay();
        $freeze = $membership->activeFreeze;

        // El vencimiento se corre recién al volver (ver Membership::unfreeze()).
        return $freeze === null ? $due : $due->addDays((int) $freeze->desde->diffInDays($freeze->hasta_previsto));
    }
}
