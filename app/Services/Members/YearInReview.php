<?php

namespace App\Services\Members;

use App\Models\Attendance;
use App\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Resumen del año de un socio en el gimnasio ("Mi año"): cuántas veces vino, qué días, su mejor
 * mes, su día y su horario favoritos y su racha más larga.
 *
 * Se calcula al momento a partir de sus ingresos (tabla attendances), así que se va llenando solo
 * a medida que el socio registra ingresos. No guarda nada. Lo usan la pantalla "Mi año" del portal
 * (App\Livewire\MemberYear) y la tarjeta del Inicio del portal.
 *
 * Es independiente del resto del portal: para llevarlo a otra instalación alcanza con copiar este
 * archivo (solo necesita los modelos Client y Attendance).
 */
class YearInReview
{
    /** Nombres de los meses, del 1 (enero) al 12 (diciembre). */
    public const array MONTHS = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
        7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    /** Nombres de los días de la semana, del 1 (lunes) al 7 (domingo), como los numera ISO. */
    public const array WEEKDAYS = [
        1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo',
    ];

    /**
     * Arma el resumen de un socio para un año.
     *
     * Precondiciones:
     * - $client existe en la base.
     * - $year es un año de cuatro cifras.
     * - Las fechas de attendances.fecha_hora están en la zona horaria de la app (hora argentina).
     *
     * Postcondiciones:
     * - "total": cantidad de ingresos registrados en el año (dos ingresos el mismo día cuentan dos).
     * - "days": cantidad de días distintos en que vino.
     * - "byDay": mapa "aaaa-mm-dd" => ingresos de ese día, solo con los días en que vino, en orden.
     * - "months": mapa 1..12 => ingresos de cada mes (0 si no vino).
     * - "bestMonth": número del mes con más ingresos (si empatan, el primero); null si no vino nunca.
     * - "favoriteWeekday": día de la semana con más ingresos, 1 (lunes) a 7 (domingo) (si empatan,
     *   el primero de la semana); null si no vino nunca.
     * - "usualTime": horario más frecuente, redondeado hacia abajo a la media hora ("19:30"); si
     *   empatan, el más temprano; null si no vino nunca.
     * - "longestWeekStreak": cantidad máxima de semanas seguidas (de lunes a domingo) con al menos
     *   un ingreso dentro del año; 0 si no vino nunca.
     * - No modifica nada.
     *
     * @param  Client  $client  Socio del resumen.
     * @param  int  $year  Año a resumir (por ejemplo 2027).
     * @return array{year: int, total: int, days: int, byDay: array<string, int>, months: array<int, int>, bestMonth: int|null, favoriteWeekday: int|null, usualTime: string|null, longestWeekStreak: int}
     */
    public function build(Client $client, int $year): array
    {
        // Primer instante del año.
        $start = CarbonImmutable::create($year)->startOfYear();
        // Último instante del año.
        $end = $start->endOfYear();

        // Momentos de cada ingreso del socio en el año, del más viejo al más nuevo.
        $moments = Attendance::query()
            // Solo los de este socio.
            ->where('client_id', $client->getKey())
            // Solo los de este año.
            ->whereBetween('fecha_hora', [$start, $end])
            // En orden cronológico.
            ->orderBy('fecha_hora')
            // Sin armar modelos: solo hace falta la fecha y hora.
            ->toBase()
            // Lista de fechas y horas tal como están en la base.
            ->pluck('fecha_hora')
            // Las convierte en fechas para poder calcular.
            ->map(fn (string $moment): CarbonImmutable => CarbonImmutable::parse($moment));

        // Ingresos por día ("2027-03-14" => 2).
        $byDay = $moments->countBy(fn (CarbonImmutable $moment): string => $moment->toDateString());

        // Ingresos por mes, con los doce meses aunque alguno esté en cero.
        $months = collect(range(1, 12))
            // Cada mes con la cantidad de ingresos que tuvo.
            ->mapWithKeys(fn (int $month): array => [$month => $moments->filter(fn (CarbonImmutable $moment): bool => $moment->month === $month)->count()]);

        // Devuelve todos los datos del resumen.
        return [
            // Año resumido.
            'year' => $year,
            // Ingresos del año.
            'total' => $moments->count(),
            // Días distintos en que vino.
            'days' => $byDay->count(),
            // Ingresos por día, solo los días en que vino.
            'byDay' => $byDay->all(),
            // Ingresos por mes.
            'months' => $months->all(),
            // Mes con más ingresos (null si no vino nunca).
            'bestMonth' => self::mostFrequent($months->filter()),
            // Día de la semana con más ingresos.
            'favoriteWeekday' => self::mostFrequent($moments->countBy(fn (CarbonImmutable $moment): int => $moment->dayOfWeekIso)),
            // Horario más frecuente, en franjas de media hora.
            'usualTime' => self::usualTime($moments),
            // Racha más larga de semanas seguidas.
            'longestWeekStreak' => self::longestWeekStreak($moments),
        ];
    }

    /**
     * Años que tiene sentido mostrar en el selector de "Mi año".
     *
     * Precondiciones:
     * - $client existe en la base.
     *
     * Postcondiciones:
     * - Devuelve los años desde el de su primer ingreso hasta el actual, del más nuevo al más viejo.
     * - Si nunca registró un ingreso, devuelve solo el año actual.
     * - No modifica nada.
     *
     * @param  Client  $client  Socio.
     * @return list<int> Años, el actual primero.
     */
    public function availableYears(Client $client): array
    {
        // Año en curso.
        $currentYear = today()->year;
        // Fecha y hora de su primer ingreso (null si nunca vino).
        $first = Attendance::query()->where('client_id', $client->getKey())->min('fecha_hora');
        // Año del primer ingreso; sin ingresos, el actual.
        $firstYear = $first === null ? $currentYear : min($currentYear, CarbonImmutable::parse($first)->year);

        // Del actual hacia atrás, hasta el primero.
        return range($currentYear, $firstYear);
    }

    /**
     * Devuelve la clave con el valor más alto de un conteo.
     *
     * Precondiciones:
     * - $counts es un mapa clave numérica => cantidad.
     *
     * Postcondiciones:
     * - Devuelve la clave con la cantidad más alta; si empatan, la clave más chica.
     * - Si $counts está vacío, devuelve null.
     *
     * @param  Collection<int, int>  $counts  Conteo por clave.
     * @return int|null La clave ganadora, o null si no hay datos.
     */
    private static function mostFrequent(Collection $counts): ?int
    {
        // Sin datos no hay ganador.
        if ($counts->isEmpty()) {
            return null;
        }

        // Cantidad más alta.
        $max = $counts->max();

        // La clave más chica entre las que alcanzan esa cantidad.
        return (int) $counts->filter(fn (int $count): bool => $count === $max)->keys()->min();
    }

    /**
     * Horario más frecuente de los ingresos, en franjas de media hora.
     *
     * Precondiciones:
     * - $moments son fechas y horas de ingresos.
     *
     * Postcondiciones:
     * - Cada ingreso cae en la franja que empieza en su hora en punto o en su media hora
     *   (19:47 cae en "19:30").
     * - Devuelve la franja con más ingresos como "hh:mm"; si empatan, la más temprana.
     * - Sin ingresos, devuelve null.
     *
     * @param  Collection<int, CarbonImmutable>  $moments  Ingresos.
     * @return string|null Franja horaria, por ejemplo "07:00" o "19:30".
     */
    private static function usualTime(Collection $moments): ?string
    {
        // Número de franja de cada ingreso: 0 = 00:00, 1 = 00:30, ..., 39 = 19:30.
        $slot = self::mostFrequent($moments->countBy(fn (CarbonImmutable $moment): int => $moment->hour * 2 + intdiv($moment->minute, 30)));

        // Sin ingresos no hay horario; si no, pasa la franja a "hh:mm".
        return $slot === null ? null : sprintf('%02d:%02d', intdiv($slot, 2), ($slot % 2) * 30);
    }

    /**
     * Racha más larga de semanas seguidas con al menos un ingreso.
     *
     * Precondiciones:
     * - $moments son fechas y horas de ingresos de un mismo año.
     *
     * Postcondiciones:
     * - Las semanas van de lunes a domingo.
     * - Devuelve la mayor cantidad de semanas consecutivas en las que hubo al menos un ingreso.
     * - Sin ingresos, devuelve 0.
     *
     * @param  Collection<int, CarbonImmutable>  $moments  Ingresos.
     * @return int Semanas seguidas.
     */
    private static function longestWeekStreak(Collection $moments): int
    {
        // Lunes de cada semana con ingresos, sin repetir y en orden ("2027-03-08", ...).
        $weeks = $moments
            // El lunes de la semana de cada ingreso.
            ->map(fn (CarbonImmutable $moment): string => $moment->startOfWeek(CarbonImmutable::MONDAY)->toDateString())
            // Una vez cada semana.
            ->unique()
            // En orden cronológico.
            ->sort()
            // Renumera las posiciones.
            ->values();

        // Mejor racha encontrada y racha que se está contando.
        [$best, $current] = [0, 0];
        // Lunes de la semana anterior con ingresos (null al empezar).
        $previous = null;

        // Recorre las semanas en orden.
        foreach ($weeks as $week) {
            // Lunes de esta semana como fecha.
            $monday = CarbonImmutable::parse($week);
            // Si es la semana siguiente a la anterior, la racha sigue; si no, empieza de nuevo.
            $current = $previous !== null && $previous->addWeek()->equalTo($monday) ? $current + 1 : 1;
            // Guarda la mejor.
            $best = max($best, $current);
            // Esta pasa a ser la anterior.
            $previous = $monday;
        }

        // Devuelve la racha más larga.
        return $best;
    }
}
