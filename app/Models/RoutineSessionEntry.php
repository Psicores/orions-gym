<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Carga (kg) que un socio usó en un ejercicio el día que lo marcó como hecho.
 */
#[Fillable(['exercise_id', 'routine_line_id', 'carga_kg'])]
class RoutineSessionEntry extends Model
{
    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Kg con dos decimales.
            'carga_kg' => 'decimal:2',
        ];
    }

    /**
     * Día hecho al que pertenece.
     *
     * @return BelongsTo<RoutineSession, $this>
     */
    public function session(): BelongsTo
    {
        // Columna routine_session_id.
        return $this->belongsTo(RoutineSession::class, 'routine_session_id');
    }

    /**
     * Ejercicio, aunque esté dado de baja.
     *
     * @return BelongsTo<Exercise, $this>
     */
    public function exercise(): BelongsTo
    {
        // Columna exercise_id, con los dados de baja.
        return $this->belongsTo(Exercise::class)->withTrashed();
    }
}
