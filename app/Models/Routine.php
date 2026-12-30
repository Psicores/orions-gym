<?php

namespace App\Models;

use Database\Factories\RoutineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Rutina de entrenamiento: una plantilla que se copia, o la rutina de un socio.
 *
 * Tiene días con nombre libre (Día A · Piernas, Día B…) que el socio rota, y cada día sus
 * renglones (ejercicio, series, repeticiones o tiempo, descanso, carga y nota).
 *
 * Un socio tiene una sola rutina activa (sin fecha_fin); al asignarle otra con assignTo(), la
 * anterior se archiva con la fecha de hoy y queda en su historial.
 */
#[Fillable([
    'nombre', 'objetivo', 'notas', 'es_plantilla', 'client_id', 'template_id', 'creada_por_user_id',
    'fecha_inicio', 'fecha_fin',
])]
class Routine extends Model
{
    /** @use HasFactory<RoutineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * Precondiciones:
     * - Las columnas existen según la migración create_routines_tables.
     *
     * Postcondiciones:
     * - es_plantilla se lee como bool; las fechas como fechas (sin hora).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Plantilla o rutina de un socio.
            'es_plantilla' => 'boolean',
            // Desde cuándo la usa el socio.
            'fecha_inicio' => 'date',
            // Hasta cuándo (null = activa).
            'fecha_fin' => 'date',
        ];
    }

    /**
     * Solo las plantillas.
     *
     * @param  Builder<Routine>  $query
     */
    public function scopeTemplates(Builder $query): void
    {
        // Marcadas como plantilla.
        $query->where('es_plantilla', true);
    }

    /**
     * Solo las rutinas de socios (activas o del historial).
     *
     * @param  Builder<Routine>  $query
     */
    public function scopeOfClients(Builder $query): void
    {
        // No son plantillas.
        $query->where('es_plantilla', false);
    }

    /**
     * Solo las rutinas activas de socios (sin fecha de fin).
     *
     * @param  Builder<Routine>  $query
     */
    public function scopeActive(Builder $query): void
    {
        // De un socio y sin fecha de fin.
        $query->where('es_plantilla', false)->whereNull('fecha_fin');
    }

    /**
     * Indica si es la rutina activa de un socio.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - true si no es plantilla y no tiene fecha de fin. No modifica nada.
     *
     * @return bool true si el socio la está usando.
     */
    public function isActive(): bool
    {
        // Rutina de socio sin fin.
        return ! $this->es_plantilla && $this->fecha_fin === null;
    }

    /**
     * Copia esta rutina (plantilla o de otro socio) como la nueva rutina activa de un socio.
     *
     * Precondiciones:
     * - La rutina existe en la base, con sus días y renglones.
     * - $client existe; $by es la cuenta del personal que la asigna.
     *
     * Postcondiciones:
     * - Todo en una transacción: las rutinas activas del socio quedan archivadas con fecha_fin
     *   de hoy, y se crea una copia completa (días y renglones, en el mismo orden) como rutina
     *   del socio, activa desde hoy, armada por $by.
     * - La copia recuerda la plantilla de origen (esta, o la de origen de esta si no es plantilla).
     * - Esta rutina no cambia: ajustar la copia no toca la plantilla.
     *
     * @param  Client  $client  Socio que recibe la rutina.
     * @param  User  $by  Quién la asigna.
     * @return Routine La rutina nueva del socio.
     */
    public function assignTo(Client $client, User $by): Routine
    {
        // Todo o nada.
        return DB::transaction(function () use ($client, $by): Routine {
            // La rutina que tenía el socio pasa al historial, con la fecha de hoy.
            self::archiveActiveOf($client);

            // Copia completa como rutina activa del socio.
            return $this->copyWith([
                // No es plantilla.
                'es_plantilla' => false,
                // Del socio.
                'client_id' => $client->getKey(),
                // De qué plantilla salió.
                'template_id' => $this->es_plantilla ? $this->getKey() : $this->template_id,
                // Quién la asignó.
                'creada_por_user_id' => $by->getKey(),
                // Activa desde hoy.
                'fecha_inicio' => today(),
                'fecha_fin' => null,
            ]);
        });
    }

    /**
     * Empieza una rutina en blanco para un socio (sin plantilla).
     *
     * Precondiciones:
     * - $client existe; $by es la cuenta del personal que la arma.
     *
     * Postcondiciones:
     * - Todo en una transacción: las rutinas activas del socio quedan archivadas con fecha_fin de
     *   hoy, y se crea su rutina activa desde hoy con el nombre indicado y un día "Día A" vacío,
     *   lista para cargar en el editor.
     *
     * @param  Client  $client  Socio.
     * @param  User  $by  Quién la arma.
     * @param  string  $nombre  Nombre de la rutina.
     * @return Routine La rutina nueva.
     */
    public static function startBlankFor(Client $client, User $by, string $nombre): Routine
    {
        // Todo o nada.
        return DB::transaction(function () use ($client, $by, $nombre): Routine {
            // La rutina que tenía el socio pasa al historial.
            self::archiveActiveOf($client);

            // Rutina activa nueva, sin plantilla.
            $routine = static::create([
                'nombre' => mb_substr(trim($nombre), 0, 120),
                'es_plantilla' => false,
                'client_id' => $client->getKey(),
                'creada_por_user_id' => $by->getKey(),
                'fecha_inicio' => today(),
            ]);

            // Un primer día vacío para empezar a cargar.
            $routine->days()->create(['nombre' => 'Día A', 'orden' => 0]);

            // La rutina lista para el editor.
            return $routine;
        });
    }

    /**
     * Pasa la rutina activa de un socio al historial, sin darle otra.
     *
     * Precondiciones:
     * - Es la rutina de un socio.
     *
     * Postcondiciones:
     * - Si estaba activa, queda con fecha_fin de hoy; si ya estaba en el historial, no cambia.
     */
    public function finish(): void
    {
        // Solo las activas se cierran; las del historial conservan su fecha.
        if ($this->isActive()) {
            // Fin hoy.
            $this->update(['fecha_fin' => today()]);
        }
    }

    /**
     * Duplica una plantilla, para armar otra parecida.
     *
     * Precondiciones:
     * - Esta rutina es una plantilla y existe en la base.
     *
     * Postcondiciones:
     * - Crea otra plantilla igual (días y renglones), llamada "<nombre> (copia)", armada por $by.
     * - Esta plantilla no cambia.
     *
     * @param  User  $by  Quién la duplica.
     * @return Routine La plantilla nueva.
     *
     * @throws LogicException Si esta rutina no es una plantilla.
     */
    public function duplicate(User $by): Routine
    {
        // Solo las plantillas se duplican así; las de socios se asignan con assignTo().
        if (! $this->es_plantilla) {
            throw new LogicException('Solo se duplican plantillas.');
        }

        // Todo o nada.
        return DB::transaction(fn (): Routine => $this->copyWith([
            // Nombre que la distingue (cortado al largo de la columna).
            'nombre' => mb_substr($this->nombre.' (copia)', 0, 120),
            // Sigue siendo plantilla, sin socio.
            'es_plantilla' => true,
            'client_id' => null,
            'template_id' => null,
            // Quién la duplicó.
            'creada_por_user_id' => $by->getKey(),
            'fecha_inicio' => null,
            'fecha_fin' => null,
        ]));
    }

    /**
     * Archiva la rutina activa de un socio (la pasa al historial).
     *
     * Precondiciones:
     * - $client existe.
     *
     * Postcondiciones:
     * - Las rutinas activas del socio quedan con fecha_fin de hoy; si no tenía, no hace nada.
     *
     * @param  Client  $client  Socio.
     * @return int Cuántas rutinas se archivaron.
     */
    public static function archiveActiveOf(Client $client): int
    {
        // Rutinas del socio sin fecha de fin: se cierran hoy.
        return static::query()->active()->where('client_id', $client->getKey())->update(['fecha_fin' => today()]);
    }

    /**
     * Crea una copia de esta rutina con sus días y renglones, cambiando los datos indicados.
     *
     * Precondiciones:
     * - Se llama dentro de una transacción.
     *
     * Postcondiciones:
     * - Crea una rutina con nombre, objetivo y notas de esta, pisados por $attributes, y una copia
     *   de cada día y de cada renglón, en el mismo orden. Esta rutina no cambia.
     *
     * @param  array<string, mixed>  $attributes  Datos de la copia que cambian.
     * @return Routine La copia.
     */
    private function copyWith(array $attributes): Routine
    {
        // La rutina nueva: lo descriptivo de esta, más lo que cambia.
        $copy = static::create([
            'nombre' => $this->nombre,
            'objetivo' => $this->objetivo,
            'notas' => $this->notas,
            ...$attributes,
        ]);

        // Cada día, en orden, con sus renglones.
        foreach ($this->days()->with('lines')->get() as $day) {
            // Copia del día.
            $dayCopy = $copy->days()->create(['nombre' => $day->nombre, 'orden' => $day->orden]);

            // Copia de cada renglón del día.
            foreach ($day->lines as $line) {
                // Mismos datos, en el día nuevo.
                $dayCopy->lines()->create($line->only(['exercise_id', 'orden', 'series', 'repeticiones', 'descanso', 'carga', 'nota']));
            }
        }

        // La copia, con sus días cargados.
        return $copy->load('days.lines');
    }

    /**
     * Día que le toca al socio: el siguiente al último que marcó como hecho.
     *
     * Precondiciones:
     * - Ninguna (los días se leen de la base si no están cargados).
     *
     * Postcondiciones:
     * - Sin días: null. Sin registros, o si el último día hecho ya no existe: el primero.
     * - Si no: el día que sigue en el orden al último hecho; después del último, vuelve al
     *   primero. No modifica nada.
     *
     * @return RoutineDay|null El día que toca.
     */
    public function nextDay(): ?RoutineDay
    {
        // Días en orden.
        $days = $this->days->values();
        if ($days->isEmpty()) {
            return null;
        }

        // Último día hecho de esta rutina (el más reciente; a igual fecha, el último registrado).
        $lastDayId = $this->sessions()->latest('fecha')->latest('id')->value('routine_day_id');
        // Posición de ese día (false si no hay o si se borró).
        $index = $lastDayId !== null ? $days->search(fn (RoutineDay $day): bool => $day->id === $lastDayId) : false;

        // El siguiente, dando la vuelta; sin referencia, el primero.
        return $index === false ? $days->first() : $days[($index + 1) % $days->count()];
    }

    /**
     * Días hechos de esta rutina.
     *
     * @return HasMany<RoutineSession, $this>
     */
    public function sessions(): HasMany
    {
        // Busca en routine_sessions las filas de esta rutina.
        return $this->hasMany(RoutineSession::class);
    }

    /**
     * Días de la rutina, en orden.
     *
     * @return HasMany<RoutineDay, $this>
     */
    public function days(): HasMany
    {
        // Busca en routine_days las filas de esta rutina, ordenadas.
        return $this->hasMany(RoutineDay::class)->orderBy('orden')->orderBy('id');
    }

    /**
     * Todos los renglones de la rutina, de todos sus días.
     *
     * @return HasManyThrough<RoutineLine, RoutineDay, $this>
     */
    public function lines(): HasManyThrough
    {
        // Renglones a través de los días.
        return $this->hasManyThrough(RoutineLine::class, RoutineDay::class);
    }

    /**
     * Socio dueño de la rutina (null en las plantillas).
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Columna client_id; incluye socios dados de baja, para el historial.
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /**
     * Plantilla de la que se copió (puede no tener).
     *
     * @return BelongsTo<Routine, $this>
     */
    public function template(): BelongsTo
    {
        // Columna template_id; incluye plantillas dadas de baja.
        return $this->belongsTo(Routine::class, 'template_id')->withTrashed();
    }

    /**
     * Cuenta del personal que la armó o la asignó.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        // Columna creada_por_user_id; incluye cuentas dadas de baja.
        return $this->belongsTo(User::class, 'creada_por_user_id')->withTrashed();
    }
}
