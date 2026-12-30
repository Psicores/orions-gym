<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\Membership;
use App\Models\Routine;
use App\Models\RoutineDay;
use App\Models\RoutineSession;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Rutinas de ejemplo, para mostrar las rutinas andando.
 *
 * Carga dos plantillas y arma hasta doce semanas de progreso para seis socios de ejemplo
 * (DemoClientSeeder), cada uno con una curva distinta, para que se vea cómo evolucionan las cargas. Lo
 * carga "php artisan db:seed" con SEED_DEMO_DATA=true; "php artisan demo:remove" lo borra (las
 * plantillas por nombre; las rutinas, el progreso y los ingresos de los socios de ejemplo se van con ellos).
 */
class DemoRoutineSeeder extends Seeder
{
    /**
     * Plantillas de ejemplo: nombre => [objetivo, días]. Cada día: nombre => renglones
     * [ejercicio, series, repeticiones, descanso, carga]. Los nombres los usa demo:remove.
     *
     * @var array<string, array{string, array<string, list<array{string, int, string, ?string, ?string}>>}>
     */
    public const array TEMPLATES = [
        'Principiante 3 días (ejemplo)' => ['Acostumbrarse al gimnasio', [
            'Día A · Piernas y glúteos' => [
                ['Sentadilla', 3, '12', '60 s', null],
                ['Prensa de piernas', 3, '12', '60 s', '40 kg'],
                ['Hip thrust', 3, '12', '60 s', null],
                ['Plancha', 3, '30 s', '45 s', null],
            ],
            'Día B · Pecho y espalda' => [
                ['Press de banca', 3, '10', '90 s', '20 kg'],
                ['Jalón al pecho', 3, '12', '60 s', null],
                ['Remo con mancuerna', 3, '12', '60 s', '10 kg'],
                ['Abdominales crunch', 3, '15', '45 s', null],
            ],
            'Día C · Hombros y brazos' => [
                ['Press militar', 3, '10', '90 s', null],
                ['Elevaciones laterales', 3, '12', '60 s', '4 kg'],
                ['Curl de bíceps con barra', 3, '12', '60 s', null],
                ['Extensión de tríceps en polea', 3, '12', '60 s', null],
            ],
        ]],
        'Fuerza 2 días (ejemplo)' => ['Ganar fuerza', [
            'Día A · Tren inferior' => [
                ['Sentadilla', 5, '5', '2 min', 'RPE 8'],
                ['Peso muerto rumano', 4, '6', '2 min', null],
                ['Estocadas', 3, '10', '90 s', null],
            ],
            'Día B · Tren superior' => [
                ['Press de banca', 5, '5', '2 min', 'RPE 8'],
                ['Dominadas', 4, '6', '2 min', null],
                ['Press militar', 4, '6', '2 min', null],
            ],
        ]],
    ];

    /**
     * Curva de cada socio: DNI => [plantilla, fuerza, semanas]. "Fuerza" multiplica la carga inicial de
     * LOADS. Cada semana es cuántos escalones lleva subidos (null: esa semana no vino); la última es
     * la actual.
     *
     * @var array<string, array{string, float, list<?int>}>
     */
    public const array PROGRESS = [
        // Lucía: sube parejo.
        '30100001' => ['Principiante 3 días (ejemplo)', 1, [0, 1, 1, 2, 3, 3, 4, 5, 5, 6, 7, 8]],
        // Martín: se estanca cinco semanas y vuelve a subir.
        '30100002' => ['Principiante 3 días (ejemplo)', 1.75, [0, 1, 2, 3, 4, 4, 4, 4, 4, 5, 6, 8]],
        // Sofía: una semana liviana cada cuatro.
        '30100003' => ['Fuerza 2 días (ejemplo)', 1.25, [0, 1, 3, 0, 2, 4, 5, 2, 4, 6, 7, 9]],
        // Julieta: corta tres semanas por vacaciones, vuelve con menos y se recupera.
        '30100004' => ['Principiante 3 días (ejemplo)', 1.25, [0, 2, 3, 4, 6, null, null, null, 2, 4, 6, 7]],
        // Diego: baja por una molestia y deja de venir, así que su rutina queda terminada.
        '30100005' => ['Principiante 3 días (ejemplo)', 2, [3, 4, 5, 6, 7, 5, 3, 1, 0, 1, 1, null]],
        // Agustina: recién empieza.
        '30100010' => ['Fuerza 2 días (ejemplo)', 1, [null, null, null, null, null, null, null, null, null, 0, 1, 2]],
    ];

    /**
     * Cargas por ejercicio: nombre => [kg iniciales, kg de cada escalón, ritmo]. Con ritmo 0,5 sube la
     * mitad de rápido que la curva del socio. Los que no están se hacen sin peso.
     *
     * @var array<string, array{float, float, float}>
     */
    private const array LOADS = [
        'Sentadilla' => [20, 2.5, 1],
        'Prensa de piernas' => [40, 5, 1],
        'Hip thrust' => [30, 5, 0.75],
        'Peso muerto rumano' => [30, 5, 0.75],
        'Estocadas' => [8, 2, 0.5],
        'Press de banca' => [20, 2.5, 0.75],
        'Jalón al pecho' => [25, 2.5, 0.75],
        'Remo con mancuerna' => [10, 2, 0.5],
        'Press militar' => [15, 2.5, 0.5],
        'Elevaciones laterales' => [4, 1, 0.5],
        'Curl de bíceps con barra' => [10, 2.5, 0.5],
        'Extensión de tríceps en polea' => [15, 2.5, 0.75],
    ];

    /**
     * Carga las plantillas, las asigna y arma el progreso de ejemplo.
     *
     * Precondiciones:
     * - Las migraciones están corridas. Para asignar, existen los socios de ejemplo.
     *
     * Postcondiciones:
     * - Existe el catálogo base de ejercicios (ExerciseSeeder) y las plantillas de TEMPLATES.
     * - Los socios de PROGRESS que existan tienen su rutina, los días hechos con sus cargas y un ingreso
     *   por cada uno de esos días (ver train()).
     * - Correrlo de nuevo no duplica nada: no se tocan las plantillas que ya existen (por nombre) ni los
     *   socios que ya tienen algún día hecho antes de hoy.
     */
    public function run(): void
    {
        // Los ejercicios que usan las plantillas.
        $this->call(ExerciseSeeder::class);

        // Quién figura armándolas: el primer administrador, o la primera cuenta (o nadie).
        $author = User::query()->where('role', 'admin')->orderBy('id')->first() ?? User::query()->orderBy('id')->first();

        // Plantillas, por nombre.
        $templates = [];
        foreach (self::TEMPLATES as $nombre => [$objetivo, $days]) {
            $templates[$nombre] = $this->template($nombre, $objetivo, $days, $author);
        }

        // Asignar pide una cuenta del personal: sin ninguna, solo quedan las plantillas.
        if ($author === null) {
            return;
        }

        foreach (self::PROGRESS as $dni => [$template, $strength, $weeks]) {
            $client = Client::query()->where('dni', $dni)->first();

            // No está cargado, o ya tiene progreso de otros días: no se toca.
            if ($client === null || $client->routineSessions()->whereDate('fecha', '<', today())->exists()) {
                continue;
            }

            // Con la rutina que ya tenga; si no tiene, una copia de la plantilla.
            $this->train($client, $client->activeRoutine ?? $templates[$template]->assignTo($client, $author), $strength, $weeks);
        }
    }

    /**
     * Crea una plantilla con sus días, si no existe.
     *
     * @param  array<string, list<array{string, int, string, ?string, ?string}>>  $days
     */
    private function template(string $nombre, string $objetivo, array $days, ?User $author): Routine
    {
        // Ya existe (aunque esté dada de baja): no se toca.
        $existing = Routine::withTrashed()->templates()->where('nombre', $nombre)->first();
        if ($existing !== null) {
            return $existing;
        }

        // La plantilla.
        $routine = Routine::create(['nombre' => $nombre, 'objetivo' => $objetivo, 'es_plantilla' => true, 'creada_por_user_id' => $author?->id, 'notas' => 'Entrada en calor: 10 minutos de bici o cinta.']);

        // Sus días, en orden.
        $order = 0;
        foreach ($days as $dayName => $lines) {
            $day = $routine->days()->create(['nombre' => $dayName, 'orden' => $order++]);

            // Sus renglones, en orden.
            foreach ($lines as $position => [$exercise, $series, $reps, $rest, $load]) {
                $day->lines()->create([
                    'exercise_id' => Exercise::withTrashed()->where('nombre', $exercise)->value('id'),
                    'orden' => $position,
                    'series' => $series,
                    'repeticiones' => $reps,
                    'descanso' => $rest,
                    'carga' => $load,
                ]);
            }
        }

        return $routine;
    }

    /**
     * Arma el pasado de un socio: los días que hizo, con sus cargas, y el ingreso al gimnasio de cada uno.
     *
     * Precondiciones:
     * - $routine es la rutina activa de $client, con sus días.
     *
     * Postcondiciones:
     * - Cada semana de $weeks que no es null tiene hechos todos los días de la rutina, con un día de
     *   descanso en el medio y nunca en domingo. El último es ayer o anteayer.
     * - La rutina empieza el primer día hecho. Si la última semana es null, termina en el último.
     *
     * @param  float  $strength  Multiplica las cargas iniciales.
     * @param  list<?int>  $weeks  Escalones subidos en cada semana (ver PROGRESS).
     */
    private function train(Client $client, Routine $routine, float $strength, array $weeks): void
    {
        $days = $routine->days()->with('lines.exercise')->get()->values();
        $memberships = $client->memberships()->orderBy('fecha_inicio')->get();
        // Fechas de los días hechos, de la primera a la última.
        $dates = [];

        foreach ($weeks as $week => $steps) {
            // Esa semana no vino.
            if ($steps === null) {
                continue;
            }

            foreach ($days as $index => $day) {
                // La última semana termina ayer; los días van de por medio.
                $date = today()->subDays((count($weeks) - 1 - $week) * 7 + ($days->count() - 1 - $index) * 2 + 1);
                // Los domingos no se entrena: pasa al sábado.
                $dates[] = $date = $date->isSunday() ? $date->subDay() : $date;

                RoutineSession::record($client, $day, $this->loads($day, $week, $steps, $strength), $date);

                // El ingreso de ese día, con la membresía que tenía entonces (o la más vieja que haya).
                $membership = $memberships->last(fn (Membership $membership): bool => $membership->fecha_inicio->lte($date)) ?? $memberships->first();
                if ($membership !== null) {
                    Attendance::create(['client_id' => $client->id, 'membership_id' => $membership->id, 'fecha_hora' => $date->copy()->setTime(18, 30)]);
                }
            }
        }

        // La rutina acompaña a los días hechos.
        $routine->update(['fecha_inicio' => $dates[0], 'fecha_fin' => end($weeks) === null ? end($dates) : null]);
    }

    /**
     * Cargas de un día hecho: sale de la carga inicial de cada ejercicio y de los escalones subidos.
     *
     * @return array<int, float> Kilos por renglón de la rutina, sin los ejercicios que van sin peso.
     */
    private function loads(RoutineDay $day, int $week, int $steps, float $strength): array
    {
        $loads = [];
        foreach ($day->lines->values() as $position => $line) {
            // Sin peso.
            if (! isset(self::LOADS[$line->exercise->nombre])) {
                continue;
            }

            [$start, $step, $pace] = self::LOADS[$line->exercise->nombre];
            // Cada ejercicio avanza a su ritmo.
            $climbed = (int) floor($steps * $pace);
            // Un día flojo cada seis semanas, distinto para cada ejercicio: una curva real no sube derecho.
            if ($climbed > 0 && ($week + $position) % 6 === 3) {
                $climbed--;
            }

            // La carga inicial, redondeada a un peso que exista, más lo subido.
            $loads[$line->id] = round($start * $strength / $step) * $step + $climbed * $step;
        }

        return $loads;
    }
}
