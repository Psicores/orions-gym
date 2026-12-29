<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Qué paga un pago de una membresía.
 *
 * El valor de texto de cada caso es lo que se guarda en la columna payments.concepto. Importa para
 * la recarga de la madrugada: solo un pago de cuota puede iniciar un mes nuevo.
 */
enum PaymentConceptEnum: string implements HasColor, HasLabel
{
    // Paga un mes, entero o la primera parte.
    case Cuota = 'cuota';
    // Paga lo que había quedado debiendo de un mes ya empezado.
    case Saldo = 'saldo';

    /**
     * Devuelve el nombre del concepto para mostrar en el panel y en el portal.
     *
     * Postcondiciones:
     * - Devuelve un texto no vacío, distinto para cada caso. No modifica nada.
     *
     * @return string Nombre legible.
     */
    public function getLabel(): string
    {
        // match exige cubrir todos los casos.
        return match ($this) {
            // Pago de un mes.
            self::Cuota => 'Cuota',
            // Pago de lo que faltaba.
            self::Saldo => 'Saldo',
        };
    }

    /**
     * Devuelve el color de Filament de la etiqueta del concepto.
     *
     * Postcondiciones:
     * - Devuelve uno de los colores del panel: gray o info. No modifica nada.
     *
     * @return string Nombre del color.
     */
    public function getColor(): string
    {
        // match exige cubrir todos los casos.
        return match ($this) {
            // Neutro: es lo habitual.
            self::Cuota => 'gray',
            // Celeste, para distinguirlo.
            self::Saldo => 'info',
        };
    }
}
