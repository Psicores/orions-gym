<?php

namespace App\Services\Owner;

use Carbon\CarbonImmutable;

/**
 * Vencimiento: el fin de un mes pagado de un socio, y cuándo lo renovó (si lo hizo).
 *
 * No es una tabla: MemberMovement lo reconstruye a partir de los pagos.
 */
final readonly class MembershipTerm
{
    /** Días sin pagar después del vencimiento a partir de los cuales el socio cuenta como baja. */
    public const int GRACE_DAYS = 30;

    /**
     * @param  int  $clientId  Socio.
     * @param  int  $membershipId  Membresía que vencía.
     * @param  CarbonImmutable  $due  Día en que vencía (sin hora).
     * @param  CarbonImmutable|null  $paidAt  Día en que pagó otra cuota (sin hora); null si no pagó.
     */
    public function __construct(
        public int $clientId,
        public int $membershipId,
        public CarbonImmutable $due,
        public ?CarbonImmutable $paidAt,
    ) {}

    /**
     * Día en que se lo cuenta como baja si no paga antes.
     *
     * Postcondiciones:
     * - Devuelve el vencimiento más GRACE_DAYS días. No modifica nada.
     */
    public function lostOn(): CarbonImmutable
    {
        // Vencimiento más el margen.
        return $this->due->addDays(self::GRACE_DAYS);
    }

    /**
     * Indica si renovó a tiempo: pagó antes de contar como baja.
     *
     * Postcondiciones:
     * - true si pagó antes del vencimiento o dentro del margen. No modifica nada.
     */
    public function isRenewed(): bool
    {
        // El día 30 ya cuenta como baja.
        return $this->paidAt !== null && $this->paidAt->lessThan($this->lostOn());
    }

    /**
     * Indica si fue baja: pasó el margen sin pagar, aunque después haya vuelto.
     *
     * Postcondiciones:
     * - false si renovó a tiempo o si todavía está dentro del margen. No modifica nada.
     */
    public function isLost(): bool
    {
        // Ya se cumplieron los días y no había pagado.
        return ! $this->isRenewed() && $this->lostOn()->lessThanOrEqualTo(CarbonImmutable::today());
    }
}
