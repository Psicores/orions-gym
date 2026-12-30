<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de un día de rutina: un ejercicio con sus series, repeticiones o tiempo, descanso,
 * carga sugerida y nota. Los textos son libres ("10-12", "30 s", "20 kg").
 */
#[Fillable(['exercise_id', 'orden', 'series', 'repeticiones', 'descanso', 'carga', 'nota'])]
class RoutineLine extends Model
{
    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Posición dentro del día.
            'orden' => 'integer',
            // Cantidad de series (null si no se indica).
            'series' => 'integer',
        ];
    }

    /**
     * Día al que pertenece.
     *
     * @return BelongsTo<RoutineDay, $this>
     */
    public function day(): BelongsTo
    {
        // Columna routine_day_id.
        return $this->belongsTo(RoutineDay::class, 'routine_day_id');
    }

    /**
     * Ejercicio del renglón; incluye los dados de baja (las rutinas viejas los conservan).
     *
     * @return BelongsTo<Exercise, $this>
     */
    public function exercise(): BelongsTo
    {
        // Columna exercise_id, con los dados de baja.
        return $this->belongsTo(Exercise::class)->withTrashed();
    }
}
