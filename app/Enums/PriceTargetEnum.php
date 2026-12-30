<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A qué precios de un plan se aplica un aumento en lote (ver App\Services\Pricing\PriceIncrease).
 */
enum PriceTargetEnum: string implements HasLabel
{
    // Precio de lista y precio en efectivo.
    case Both = 'ambos';
    // Solo el precio de lista.
    case List = 'lista';
    // Solo el precio en efectivo.
    case Cash = 'efectivo';

    /**
     * Texto de la opción.
     *
     * Postcondiciones:
     * - Devuelve un texto no vacío, distinto para cada caso. No modifica nada.
     *
     * @return string Nombre legible.
     */
    public function getLabel(): string
    {
        // Elige el texto según el caso actual.
        return match ($this) {
            // Los dos.
            self::Both => 'Los dos precios',
            // El normal.
            self::List => 'Solo el precio de lista',
            // El de efectivo.
            self::Cash => 'Solo el precio en efectivo',
        };
    }
}
