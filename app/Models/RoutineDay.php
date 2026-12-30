<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Día de una rutina (Día A · Piernas), con sus renglones en orden.
 */
#[Fillable(['nombre', 'orden'])]
class RoutineDay extends Model
{
    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Posición dentro de la rutina.
            'orden' => 'integer',
        ];
    }

    /**
     * Rutina a la que pertenece.
     *
     * @return BelongsTo<Routine, $this>
     */
    public function routine(): BelongsTo
    {
        // Columna routine_id; incluye rutinas dadas de baja.
        return $this->belongsTo(Routine::class)->withTrashed();
    }

    /**
     * Renglones del día, en orden.
     *
     * @return HasMany<RoutineLine, $this>
     */
    public function lines(): HasMany
    {
        // Busca en routine_lines las filas de este día, ordenadas.
        return $this->hasMany(RoutineLine::class)->orderBy('orden')->orderBy('id');
    }
}
