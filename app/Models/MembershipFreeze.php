<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Congelamiento: un período en el que una membresía estuvo pausada (vacaciones, lesión) sin
 * perder días ni clases.
 *
 * Se crea con Membership::freeze() y se cierra con Membership::unfreeze(); no se edita ni se borra.
 */
#[Fillable([
    'membership_id',
    'desde',
    'hasta_previsto',
    'reanudada_el',
    'motivo',
    'congelada_por_user_id',
    'reanudada_por_user_id',
])]
class MembershipFreeze extends Model
{
    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas desde el modelo.
     *
     * Postcondiciones:
     * - Las tres fechas se leen como objetos Carbon (reanudada_el puede ser null).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Devuelve el mapa "columna => tipo" que Eloquent aplica automáticamente.
        return [
            // Primer día congelada.
            'desde' => 'date',
            // Día previsto de vuelta.
            'hasta_previsto' => 'date',
            // Día en que volvió (null si sigue congelada).
            'reanudada_el' => 'date',
        ];
    }

    /**
     * Membresía que se congeló.
     *
     * Postcondiciones:
     * - Devuelve la relación, sin ejecutar la consulta. No modifica datos.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        // Une membership_freezes.membership_id con memberships.id.
        return $this->belongsTo(Membership::class);
    }

    /**
     * Quién congeló la membresía.
     *
     * Postcondiciones:
     * - Devuelve la relación, incluidas las cuentas dadas de baja. No modifica datos.
     *
     * @return BelongsTo<User, $this>
     */
    public function congeladaPor(): BelongsTo
    {
        // La columna no sigue la convención, por eso se indica.
        return $this->belongsTo(User::class, 'congelada_por_user_id')->withTrashed();
    }

    /**
     * Quién la reanudó antes de tiempo (null si volvió sola).
     *
     * Postcondiciones:
     * - Devuelve la relación, incluidas las cuentas dadas de baja. No modifica datos.
     *
     * @return BelongsTo<User, $this>
     */
    public function reanudadaPor(): BelongsTo
    {
        // La columna no sigue la convención, por eso se indica.
        return $this->belongsTo(User::class, 'reanudada_por_user_id')->withTrashed();
    }

    /**
     * Resume el congelamiento en un renglón, para el historial de la ficha.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Abierto: "Desde el 02/01/2027, vuelve el 17/01/2027".
     * - Cerrado: "02/01/2027 al 17/01/2027 (15 días)".
     * - En los dos casos sigue, si hay, el motivo, y quién lo cargó. No modifica nada.
     *
     * @return string Texto para la ficha.
     */
    public function summary(): string
    {
        // Fechas, según si ya volvió o no.
        $period = $this->reanudada_el === null
            // Sigue congelada.
            ? "Desde el {$this->desde->format('d/m/Y')}, vuelve el {$this->hasta_previsto->format('d/m/Y')}"
            // Ya volvió: cuántos días se corrió el vencimiento.
            : "{$this->desde->format('d/m/Y')} al {$this->reanudada_el->format('d/m/Y')} ({$this->days()} días)";

        // Motivo (si se anotó) y quién la congeló.
        return implode(' · ', array_filter([$period, $this->motivo, 'Congeló '.$this->congeladaPor->name]));
    }

    /**
     * Días que estuvo congelada.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Cerrado: días entre desde y reanudada_el (0 si se reanudó el mismo día).
     * - Abierto: 0, porque todavía no corrió ningún vencimiento. No modifica nada.
     *
     * @return int Cantidad de días.
     */
    public function days(): int
    {
        // Sin cerrar no hay días que contar.
        return $this->reanudada_el === null ? 0 : (int) $this->desde->diffInDays($this->reanudada_el);
    }
}
