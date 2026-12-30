<?php

namespace App\Services\Owner;

use App\Enums\MembershipStatusEnum;
use App\Enums\PaymentConceptEnum;
use App\Models\Membership;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Altas, bajas y renovaciones de socios, para el tablero del dueño.
 *
 * La membresía se renueva sobre la misma fila y no guarda los meses anteriores. Por eso se
 * reconstruyen con los pagos de cuota vigentes: cada uno guarda el vencimiento de antes y el de
 * después (ver Membership::paymentSnapshot()).
 *
 * Definiciones:
 * - Renovación: de los socios que vencían en el mes, los que pagaron otra cuota antes de los
 *   MembershipTerm::GRACE_DAYS días.
 * - Baja: un socio que cumplió esos días vencido y sin pagar. Una congelada no vence.
 * - Alta: la primera cuota de un socio nuevo, o la cuota de uno que era baja y volvió.
 *
 * Los socios importados no son altas: su primera cuota acá renueva una membresía que ya traían.
 * Los pagos anteriores a que se guardara el vencimiento no permiten saberlo y no se cuentan.
 */
class MemberMovement
{
    /** @var Collection<int, MembershipTerm>|null Vencimientos ya calculados. */
    private ?Collection $terms = null;

    /** @var Collection<int, Payment>|null Cuotas vigentes ya leídas. */
    private ?Collection $fees = null;

    /**
     * Altas y bajas entre dos días, inclusive.
     *
     * Precondiciones:
     * - $from no es posterior a $to.
     *
     * Postcondiciones:
     * - new: socios que pagaron su primera cuota. returned: socios que eran baja y volvieron a pagar.
     *   Un socio cuenta una sola vez entre las dos.
     * - lost: vencimientos que se volvieron baja en el período, el más nuevo primero, uno por socio.
     * - No modifica datos.
     *
     * @return array{new: int, returned: int, lost: Collection<int, MembershipTerm>}
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Si un día cae dentro del período.
        $inside = fn (?CarbonImmutable $day): bool => $day !== null && $day->betweenIncluded($from->startOfDay(), $to->endOfDay());

        // Volvieron: pagaron cuando ya eran baja.
        $returned = $this->terms()
            ->filter(fn (MembershipTerm $term): bool => $inside($term->paidAt) && ! $term->isRenewed())
            ->pluck('clientId')->unique();

        // Nuevos: su primera cuota no renovó nada, abrió la membresía.
        $new = $this->fees()->groupBy('client_id')
            ->map(fn (Collection $fees): Payment => $fees->first())
            ->filter(fn (Payment $fee): bool => $inside($fee->fecha_pago->toImmutable()) && $this->opensMembership($fee))
            ->keys()->diff($returned);

        return [
            'new' => $new->count(),
            'returned' => $returned->count(),
            // Bajas por el día en que se cumplió el margen.
            'lost' => $this->terms()
                ->filter(fn (MembershipTerm $term): bool => $term->isLost() && $inside($term->lostOn()))
                ->sortByDesc(fn (MembershipTerm $term): int => $term->due->getTimestamp())
                ->unique('clientId')->values(),
        ];
    }

    /**
     * Qué pasó con los socios que vencían en un mes.
     *
     * Precondiciones:
     * - $month es cualquier día del mes.
     *
     * Postcondiciones:
     * - total = renewed + lost + pending, un vencimiento por socio (el último del mes).
     * - pending: no pagaron, pero todavía no pasó el margen (o ni siquiera vencieron).
     * - rate: renewed sobre total, en porcentaje entero; null si no vencía nadie.
     * - No modifica datos.
     *
     * @return array{total: int, renewed: int, lost: int, pending: int, rate: int|null}
     */
    public function renewals(CarbonImmutable $month): array
    {
        // Vencimientos del mes, uno por socio.
        $terms = $this->terms()
            ->filter(fn (MembershipTerm $term): bool => $term->due->isSameMonth($month))
            ->sortByDesc(fn (MembershipTerm $term): int => $term->due->getTimestamp())
            ->unique('clientId');

        // Cuántos hay de cada uno.
        $total = $terms->count();
        $renewed = $terms->filter->isRenewed()->count();
        $lost = $terms->filter->isLost()->count();

        return [
            'total' => $total,
            'renewed' => $renewed,
            'lost' => $lost,
            // Lo que queda sin definir.
            'pending' => $total - $renewed - $lost,
            // Sin vencimientos no hay porcentaje.
            'rate' => $total === 0 ? null : (int) round($renewed * 100 / $total),
        ];
    }

    /**
     * Todos los vencimientos de todos los socios, pagados y sin pagar.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Uno por cada cuota que corrió un vencimiento, y uno por cada membresía que no está congelada
     *   (el que tiene ahora, todavía sin pagar).
     * - Si el socio siguió con otra membresía (cambio de plan), el de la anterior queda pagado con la
     *   primera cuota de la nueva que llega más lejos. Si la nueva todavía no se cobró o está
     *   congelada, el de la anterior no cuenta: el que vale es el de la nueva.
     * - Se calcula una sola vez por instancia. No modifica datos.
     *
     * @return Collection<int, MembershipTerm>
     */
    public function terms(): Collection
    {
        // Ya calculados.
        if ($this->terms !== null) {
            return $this->terms;
        }

        // Cuotas que renovaron: el vencimiento de antes se pagó ese día.
        $paid = $this->fees()
            ->filter(fn (Payment $fee): bool => $this->movesDueDate($fee))
            ->map(fn (Payment $fee): MembershipTerm => new MembershipTerm(
                $fee->client_id,
                $fee->membership_id,
                CarbonImmutable::parse($fee->membresia_antes['fecha_vencimiento']),
                $fee->fecha_pago->toImmutable()->startOfDay(),
            ));

        // Membresías y cuotas de cada socio.
        $memberships = Membership::query()->get(['id', 'client_id', 'estado', 'fecha_inicio', 'fecha_vencimiento'])->groupBy('client_id');
        $fees = $this->fees()->groupBy('client_id');

        // El vencimiento actual de cada membresía que está corriendo o ya terminó.
        $open = $memberships->flatMap(fn (Collection $own, int $clientId): Collection => $own
            ->reject(fn (Membership $membership): bool => $membership->estado === MembershipStatusEnum::Congelada)
            ->map(fn (Membership $membership): ?MembershipTerm => $this->openTerm($membership, $own, $fees->get($clientId, new Collection)))
            ->filter());

        return $this->terms = $paid->concat($open)->values();
    }

    /**
     * Vencimiento actual de una membresía, mirando si el socio siguió con otra.
     *
     * Postcondiciones:
     * - Devuelve null si otra membresía suya, sin cobrar o congelada, ocupa su lugar.
     * - No modifica datos.
     *
     * @param  Membership  $membership  Membresía a mirar.
     * @param  Collection<int, Membership>  $own  Todas las del socio.
     * @param  Collection<int, Payment>  $fees  Todas sus cuotas vigentes, de la más vieja a la más nueva.
     */
    private function openTerm(Membership $membership, Collection $own, Collection $fees): ?MembershipTerm
    {
        // Cuándo vence.
        $due = $membership->fecha_vencimiento->toImmutable()->startOfDay();

        // Primera cuota de otra membresía que lo deja al día más allá de esa fecha.
        $next = $fees->first(fn (Payment $fee): bool => $fee->membership_id !== $membership->id
            && $fee->membresia_despues['fecha_vencimiento'] > $due->toDateString());

        // Siguió con otra: es una renovación (o una vuelta, si tardó).
        if ($next !== null) {
            return new MembershipTerm($membership->client_id, $membership->id, $due, $next->fecha_pago->toImmutable()->startOfDay());
        }

        // Sin cuotas de por medio, otra membresía que arrancó dentro del margen lo reemplaza.
        $replaced = $own->contains(fn (Membership $other): bool => $other->id !== $membership->id
            && ($other->fecha_vencimiento->isAfter($due) || ($other->fecha_vencimiento->isSameDay($due) && $other->id > $membership->id))
            && $other->fecha_inicio->isBefore($due->addDays(MembershipTerm::GRACE_DAYS)));

        return $replaced ? null : new MembershipTerm($membership->client_id, $membership->id, $due, null);
    }

    /**
     * Cuotas vigentes que guardaron el vencimiento, de la más vieja a la más nueva.
     *
     * @return Collection<int, Payment>
     */
    private function fees(): Collection
    {
        // Una sola lectura por instancia, con lo justo: son todas las del gimnasio.
        return $this->fees ??= Payment::query()->active()
            ->where('concepto', PaymentConceptEnum::Cuota)
            // Los pagos viejos no guardaron cómo estaba la membresía.
            ->whereNotNull('membresia_antes')->whereNotNull('membresia_despues')
            ->orderBy('fecha_pago')->orderBy('id')
            ->get(['id', 'client_id', 'membership_id', 'fecha_pago', 'membresia_antes', 'membresia_despues'])
            ->toBase();
    }

    /**
     * Indica si la cuota corrió el vencimiento (renovó o adelantó un mes).
     */
    private function movesDueDate(Payment $fee): bool
    {
        // Compara las dos fotos.
        return $fee->membresia_antes['fecha_vencimiento'] !== $fee->membresia_despues['fecha_vencimiento'];
    }

    /**
     * Indica si la cuota es la primera de una membresía recién creada.
     */
    private function opensMembership(Payment $fee): bool
    {
        // Pagó el mes que ya tenía cargado, sin correr la fecha.
        return ! $this->movesDueDate($fee);
    }
}
