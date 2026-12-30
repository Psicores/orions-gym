<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Situación del certificado de salud de un socio.
 *
 * No se guarda en la base: se calcula con el archivo y su fecha (ver
 * Client::healthCertificateStatus()). Solo informa; nunca bloquea el ingreso.
 */
enum HealthCertificateStatusEnum: string implements HasColor, HasLabel
{
    // No hay archivo ni fecha.
    case Missing = 'falta';
    // Hay archivo, pero no se cargó hasta cuándo sirve.
    case Undated = 'sin_fecha';
    // Vale por más de 30 días.
    case Valid = 'vigente';
    // Vence dentro de los próximos 30 días (hoy inclusive).
    case Expiring = 'por_vencer';
    // Venció antes de hoy.
    case Expired = 'vencido';

    /**
     * Nombre de la situación para mostrar en el panel.
     *
     * Postcondiciones:
     * - Devuelve un texto no vacío, distinto para cada caso. No modifica nada.
     *
     * @return string Nombre legible.
     */
    public function getLabel(): string
    {
        // Elige el texto según el caso actual; match exige cubrir todos los casos.
        return match ($this) {
            // Nunca lo trajo.
            self::Missing => 'Sin certificado',
            // Falta cargar la fecha.
            self::Undated => 'Sin fecha',
            // Al día.
            self::Valid => 'Vigente',
            // Hay que pedirle uno nuevo pronto.
            self::Expiring => 'Por vencer',
            // Hay que pedirle uno nuevo.
            self::Expired => 'Vencido',
        };
    }

    /**
     * Color de la situación.
     *
     * Postcondiciones:
     * - Devuelve un color de Filament; ámbar para lo que hay que pedir, nunca rojo. No modifica nada.
     *
     * @return string Color.
     */
    public function getColor(): string
    {
        // Elige el color según el caso actual.
        return match ($this) {
            // Al día: verde.
            self::Valid => 'success',
            // Vencido o por vencer: ámbar.
            self::Expiring, self::Expired => 'warning',
            // Sin dato: gris.
            self::Missing, self::Undated => 'gray',
        };
    }
}
