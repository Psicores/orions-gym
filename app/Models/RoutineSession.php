<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Día de rutina que un socio marcó como hecho, con la carga que usó en cada ejercicio.
 * Hay uno solo por socio, día y fecha: marcarlo de nuevo lo actualiza.
 */
#[Fillable(['client_id', 'routine_id', 'routine_day_id', 'dia_nombre', 'fecha'])]
class RoutineSession extends Model
{
    /** Carga máxima que se acepta, en kg (lo que entra en decimal(6,2) con margen). */
    public const float MAX_KG = 999.0;

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Fecha sin hora.
            'fecha' => 'date',
        ];
    }

    /**
     * Registra que el socio hizo un día de su rutina (hoy, o la fecha indicada), con las cargas
     * que anotó.
     *
     * Precondiciones:
     * - $day es un día de la rutina activa de $client (lo verifica quien llama).
     * - $loads es [id de renglón del día => carga en kg]; los valores vacíos se ignoran.
     *
     * Postcondiciones:
     * - Todo en una transacción: existe un registro de esa fecha para ese socio y ese día (si ya
     *   estaba, se reusa), con el nombre del día copiado, y sus cargas quedan exactamente las
     *   anotadas ahora (las anteriores de esa fecha se reemplazan). Cada carga guarda el ejercicio
     *   del renglón; los renglones que no son de ese día se ignoran.
     *
     * @param  Client  $client  Socio.
     * @param  RoutineDay  $day  Día hecho.
     * @param  array<int|string, mixed>  $loads  Cargas por renglón.
     * @param  CarbonInterface|null  $on  Fecha del día hecho (null: hoy; los datos de ejemplo usan otras).
     * @return RoutineSession El registro de esa fecha.
     *
     * @throws InvalidArgumentException Si una carga no es un número entre 0 y MAX_KG.
     */
    public static function record(Client $client, RoutineDay $day, array $loads, ?CarbonInterface $on = null): RoutineSession
    {
        // Fecha del día hecho, sin hora.
        $date = ($on ?? today())->copy()->startOfDay();

        // Cargas válidas por renglón (las vacías se descartan).
        $clean = [];
        foreach ($loads as $lineId => $value) {
            // Sin valor: no anotó nada en ese ejercicio.
            if ($value === null || trim((string) $value) === '') {
                continue;
            }

            // Acepta coma decimal ("22,5").
            $number = str_replace(',', '.', trim((string) $value));
            // Tiene que ser un número dentro del rango.
            if (! is_numeric($number) || (float) $number < 0 || (float) $number > self::MAX_KG) {
                throw new InvalidArgumentException("Carga inválida: {$value}");
            }

            // Guarda redondeado a dos decimales.
            $clean[(int) $lineId] = round((float) $number, 2);
        }

        // Todo o nada.
        return DB::transaction(function () use ($client, $day, $clean, $date): RoutineSession {
            // Registro de esa fecha para este día, si ya lo marcó (whereDate: en SQLite la fecha guarda hora).
            $session = static::query()
                ->where('client_id', $client->getKey())
                ->where('routine_day_id', $day->getKey())
                ->whereDate('fecha', $date)
                ->first()
                // Si no, lo crea.
                ?? static::create([
                    'client_id' => $client->getKey(),
                    'routine_id' => $day->routine_id,
                    'routine_day_id' => $day->getKey(),
                    'dia_nombre' => $day->nombre,
                    'fecha' => $date,
                ]);

            // Las cargas de esa fecha se reemplazan por las nuevas.
            $session->entries()->delete();

            // Renglones del día, para saber el ejercicio de cada carga.
            $lines = $day->lines()->get()->keyBy('id');
            foreach ($clean as $lineId => $kg) {
                // Un renglón que no es de este día no cuenta.
                if (! $lines->has($lineId)) {
                    continue;
                }

                // Carga del ejercicio.
                $session->entries()->create([
                    'exercise_id' => $lines[$lineId]->exercise_id,
                    'routine_line_id' => $lineId,
                    'carga_kg' => $kg,
                ]);
            }

            // El registro, con sus cargas.
            return $session->load('entries');
        });
    }

    /**
     * Cargas anotadas en este día.
     *
     * @return HasMany<RoutineSessionEntry, $this>
     */
    public function entries(): HasMany
    {
        // Busca en routine_session_entries las filas de este registro.
        return $this->hasMany(RoutineSessionEntry::class);
    }

    /**
     * Socio que lo hizo.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Columna client_id.
        return $this->belongsTo(Client::class);
    }

    /**
     * Día de la rutina (null si después se borró del editor).
     *
     * @return BelongsTo<RoutineDay, $this>
     */
    public function day(): BelongsTo
    {
        // Columna routine_day_id.
        return $this->belongsTo(RoutineDay::class, 'routine_day_id');
    }
}
