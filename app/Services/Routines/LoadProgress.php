<?php

namespace App\Services\Routines;

use App\Models\Client;
use App\Models\Exercise;
use App\Models\RoutineSessionEntry;
use Carbon\CarbonImmutable;

/**
 * Evolución de las cargas de un socio, ejercicio por ejercicio.
 *
 * Junta lo que el socio anotó al marcar días como hechos, de todas sus rutinas: la evolución se
 * mira por ejercicio, aunque haya cambiado de rutina.
 */
class LoadProgress
{
    /**
     * Arma la evolución de cargas de un socio.
     *
     * Precondiciones:
     * - $client existe.
     *
     * Postcondiciones:
     * - Devuelve una fila por ejercicio con al menos una carga, ordenadas por nombre:
     *   exercise (aunque esté dado de baja), points (lista de [fecha, kg] de la más vieja a la
     *   más nueva; si un día tiene dos cargas del mismo ejercicio, queda la mayor), first, last
     *   (kg) y delta (last − first).
     * - Con $since, solo cuenta las cargas desde esa fecha. No modifica nada.
     *
     * @param  Client  $client  Socio.
     * @param  CarbonImmutable|null  $since  Desde qué fecha (null: todas).
     * @return list<array{exercise: Exercise, points: list<array{CarbonImmutable, float}>, first: float, last: float, delta: float}>
     */
    public static function forClient(Client $client, ?CarbonImmutable $since = null): array
    {
        // Cargas del socio con la fecha del día hecho y el ejercicio.
        $entries = RoutineSessionEntry::query()
            ->join('routine_sessions', 'routine_sessions.id', '=', 'routine_session_entries.routine_session_id')
            ->where('routine_sessions.client_id', $client->getKey())
            ->when($since !== null, fn ($query) => $query->whereDate('routine_sessions.fecha', '>=', $since))
            ->orderBy('routine_sessions.fecha')
            ->select('routine_session_entries.*', 'routine_sessions.fecha as fecha')
            ->with('exercise')
            ->get();

        // Una fila por ejercicio.
        $rows = [];
        foreach ($entries->groupBy('exercise_id') as $group) {
            // La mayor carga de cada fecha, en orden.
            $points = $group
                ->groupBy(fn (RoutineSessionEntry $entry): string => CarbonImmutable::parse($entry->getAttribute('fecha'))->toDateString())
                ->map(fn ($day, string $date): array => [CarbonImmutable::parse($date), (float) $day->max('carga_kg')])
                ->values()
                ->all();

            // Primera y última carga.
            $first = $points[0][1];
            $last = $points[count($points) - 1][1];

            // Fila del ejercicio.
            $rows[] = [
                'exercise' => $group->first()->exercise,
                'points' => $points,
                'first' => $first,
                'last' => $last,
                'delta' => round($last - $first, 2),
            ];
        }

        // Alfabético por ejercicio.
        usort($rows, fn (array $a, array $b): int => strcmp($a['exercise']->nombre, $b['exercise']->nombre));

        return $rows;
    }

    /**
     * Puntos de una línea SVG chica (sparkline) para una evolución.
     *
     * Precondiciones:
     * - $points es la lista de [fecha, kg] de forClient().
     *
     * Postcondiciones:
     * - Devuelve el atributo points de un <polyline> en un lienzo de $width × $height: x
     *   repartido por posición, y de abajo (mínimo) hacia arriba (máximo). Un solo punto queda
     *   en el medio. No modifica nada.
     *
     * @param  list<array{CarbonImmutable, float}>  $points  Evolución.
     * @param  int  $width  Ancho del lienzo.
     * @param  int  $height  Alto del lienzo.
     * @return string Coordenadas "x,y x,y …".
     */
    public static function sparkline(array $points, int $width = 120, int $height = 32): string
    {
        // Valores, mínimo, máximo y cantidad.
        $values = array_column($points, 1);
        $min = min($values);
        $max = max($values);
        $count = count($values);

        // Coordenadas de cada punto (con 2 px de margen arriba y abajo).
        $coordinates = [];
        foreach ($values as $index => $value) {
            // Un solo punto: al medio; si no, repartidos de punta a punta.
            $x = $count === 1 ? $width / 2 : $index * $width / ($count - 1);
            // Todo igual: al medio; si no, el máximo arriba.
            $y = $max === $min ? $height / 2 : 2 + ($max - $value) * ($height - 4) / ($max - $min);
            $coordinates[] = round($x, 1).','.round($y, 1);
        }

        return implode(' ', $coordinates);
    }
}
