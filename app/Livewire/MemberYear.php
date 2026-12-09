<?php

namespace App\Livewire;

use App\Models\Client;
use App\Services\Members\YearInReview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Mi año" del portal del socio: cuántas veces vino al gimnasio en el año, un calendario de los
 * doce meses con los días en que vino y sus datos destacados (ver App\Services\Members\YearInReview).
 * Desde acá también puede compartir una imagen con su resumen (resources/js/resumen-anual.js).
 */
#[Layout('layouts::member')]
#[Title('Mi año')]
class MemberYear extends Component
{
    /** Año que se está mirando (en la URL como ?anio=2027). Null = el año en curso. */
    #[Url(as: 'anio')]
    public ?int $year = null;

    /**
     * Arma la pantalla con el resumen del año elegido.
     *
     * Precondiciones:
     * - Hay un socio con sesión en el guard "client" (lo garantiza la ruta).
     *
     * Postcondiciones:
     * - Si el año pedido no está entre los disponibles (desde su primer ingreso hasta hoy), muestra
     *   el año en curso.
     * - La vista recibe: $summary (YearInReview::build()), $years (años para el selector),
     *   $calendar (los doce meses listos para dibujar), $gymName (config gym.name), $share (datos
     *   para la imagen de Compartir) y los nombres de meses y días.
     * - No modifica nada.
     */
    public function render(): View
    {
        /** @var Client $client Socio con la sesión abierta. */
        $client = Auth::guard('client')->user();
        // Calculador del resumen.
        $review = app(YearInReview::class);
        // Años que se pueden elegir, el actual primero.
        $years = $review->availableYears($client);
        // El pedido si es válido; si no, el actual.
        $year = in_array($this->year, $years, true) ? $this->year : $years[0];
        // Resumen del año.
        $summary = $review->build($client, $year);
        // Nombre con el que se presenta el gimnasio.
        $gymName = (string) config('gym.name');

        // Entrega todo a la vista.
        return view('livewire.member-year', [
            // Datos del año.
            'summary' => $summary,
            // Años para el selector.
            'years' => $years,
            // Los doce meses armados como calendario.
            'calendar' => self::calendar($year, $summary['byDay']),
            // Nombre del gimnasio.
            'gymName' => $gymName,
            // Nombres de los meses.
            'monthNames' => YearInReview::MONTHS,
            // Nombres de los días.
            'weekdayNames' => YearInReview::WEEKDAYS,
            // Lo que necesita el botón Compartir para dibujar la imagen.
            'share' => [
                // Nombre de pila del socio (nada de DNI ni contacto).
                'nombre' => $client->nombre,
                // Nombre del gimnasio.
                'gimnasio' => $gymName,
                // Año del resumen.
                'anio' => $year,
                // Hoy, para marcar como "por venir" los días que todavía no llegaron.
                'hoy' => today()->toDateString(),
                // Ingresos del año.
                'total' => $summary['total'],
                // Días en que vino ("aaaa-mm-dd").
                'dias' => array_keys($summary['byDay']),
                // Datos destacados ya escritos (o null si todavía no hay).
                'mejorMes' => $summary['bestMonth'] ? YearInReview::MONTHS[$summary['bestMonth']] : null,
                'diaFavorito' => $summary['favoriteWeekday'] ? YearInReview::WEEKDAYS[$summary['favoriteWeekday']] : null,
                'horario' => $summary['usualTime'],
                // Logo del gimnasio (mismo origen, así la imagen se puede exportar).
                'logo' => asset('images/icons/icon-512.png'),
            ],
        ]);
    }

    /**
     * Arma los doce meses de un año como calendario de semanas de lunes a domingo.
     *
     * Precondiciones:
     * - $byDay es un mapa "aaaa-mm-dd" => ingresos de ese día.
     *
     * Postcondiciones:
     * - Devuelve una lista de doce meses, cada uno con "month" (1 a 12), "blanks" (días vacíos antes
     *   del 1, para que el 1 caiga en su día de la semana) y "days": cada día con "date", "number",
     *   "visits" (ingresos de ese día), "future" (todavía no llegó) y "today" (es hoy).
     * - No modifica nada.
     *
     * @param  int  $year  Año a dibujar.
     * @param  array<string, int>  $byDay  Ingresos por día.
     * @return list<array{month: int, blanks: int, days: list<array{date: string, number: int, visits: int, future: bool, today: bool}>}>
     */
    private static function calendar(int $year, array $byDay): array
    {
        // Hoy, para separar lo que ya pasó de lo que viene.
        $today = CarbonImmutable::today();
        // Meses armados.
        $months = [];

        // Recorre los doce meses.
        foreach (range(1, 12) as $month) {
            // Primer día del mes.
            $first = CarbonImmutable::create($year, $month);
            // Días del mes.
            $days = [];

            // Recorre cada día del mes.
            for ($day = $first; $day->month === $month; $day = $day->addDay()) {
                // Fecha como texto, la misma clave que $byDay.
                $date = $day->toDateString();
                // Datos del día.
                $days[] = [
                    // Fecha completa.
                    'date' => $date,
                    // Número del día.
                    'number' => $day->day,
                    // Ingresos de ese día (0 si no vino).
                    'visits' => $byDay[$date] ?? 0,
                    // Todavía no llegó.
                    'future' => $day->greaterThan($today),
                    // Es hoy.
                    'today' => $day->equalTo($today),
                ];
            }

            // Mes con los huecos del principio (lunes = 0 huecos, domingo = 6).
            $months[] = ['month' => $month, 'blanks' => $first->dayOfWeekIso - 1, 'days' => $days];
        }

        // Devuelve los doce meses.
        return $months;
    }
}
