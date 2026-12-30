<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Payment;
use App\Services\Income\IncomeEntry;
use App\Services\Income\IncomeReport;
use App\Services\Owner\MemberMovement;
use App\Services\Owner\MembershipTerm;
use App\Services\Owner\OwnerReport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Tablero del dueño: si el gimnasio crece o se achica, mes a mes, comparado con el anterior.
 *
 * Solo lee. Las definiciones de alta, baja y renovación están en MemberMovement.
 */
class OwnerDashboard extends Page
{
    // Solo administradores.
    use AdminOnly;

    protected string $view = 'filament.pages.owner-dashboard';

    // URL en castellano: /admin/tablero.
    protected static ?string $slug = 'tablero';

    protected static ?string $title = 'Tablero del dueño';

    protected static ?string $navigationLabel = 'Tablero';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    // Mismo número que Ingresos y Manual de uso: queda entre los dos, por el orden de los archivos.
    protected static ?int $navigationSort = 3;

    /** Días de la semana, como los numera Carbon (1 lunes … 7 domingo). */
    public const array DAYS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    /** Mes que se mira (Y-m); vacío = el actual. */
    #[Url]
    public string $mes = '';

    /**
     * Pasa al mes anterior o al siguiente.
     *
     * Postcondiciones:
     * - mes queda en el mes pedido, sin pasarse del primero con datos ni del actual (ver month()).
     *
     * @param  int  $months  -1 o 1.
     */
    public function move(int $months): void
    {
        // Un paso por vez, venga lo que venga del navegador.
        $this->mes = $this->month()->addMonths($months < 0 ? -1 : 1)->format('Y-m');
        // Lo corrige si se pasó.
        $this->mes = $this->month()->format('Y-m');
    }

    /**
     * Primer día del mes que se mira.
     *
     * Postcondiciones:
     * - Vacío o inválido vale el mes actual; fuera de los meses con datos, el más cercano.
     */
    public function month(): CarbonImmutable
    {
        // Mes en curso.
        $current = CarbonImmutable::today()->startOfMonth();

        // Solo año y mes válidos.
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->mes)) {
            return $current;
        }

        // Entre el primero con datos y el actual.
        return CarbonImmutable::createFromFormat('!Y-m-d', "{$this->mes}-01")->max($this->firstMonth())->min($current);
    }

    /**
     * Primer mes con algún socio, cobro o entrada.
     */
    public function firstMonth(): CarbonImmutable
    {
        // La fecha más vieja de las tres; hoy si todavía no hay nada.
        $oldest = collect([
            Client::withTrashed()->toBase()->min('created_at'),
            Payment::query()->toBase()->min('fecha_pago'),
            Attendance::query()->toBase()->min('fecha_hora'),
        ])->filter()->min();

        return CarbonImmutable::parse($oldest ?? 'today')->startOfMonth();
    }

    /**
     * Datos para la vista.
     *
     * Postcondiciones:
     * - El mes en curso se compara con los mismos días del mes anterior; uno terminado, con el mes
     *   anterior entero.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        // Mes que se mira y si todavía no terminó.
        $from = $this->month();
        $isCurrent = $from->isSameMonth(CarbonImmutable::today());
        $to = $isCurrent ? CarbonImmutable::today() : $from->endOfMonth()->startOfDay();

        // Mes anterior: hasta el mismo día, o entero.
        $previousFrom = $from->subMonth();
        $previousEnd = $previousFrom->endOfMonth()->startOfDay();
        $previousTo = $isCurrent ? $previousFrom->addDays($to->day - 1)->min($previousEnd) : $previousEnd;

        $movement = app(MemberMovement::class);
        $report = app(OwnerReport::class);

        // Altas y bajas de los dos períodos.
        $now = $movement->between($from, $to);
        $before = $movement->between($previousFrom, $previousTo);

        return [
            'month' => $from,
            'to' => $to,
            'isCurrent' => $isCurrent,
            'isFirst' => $from->lessThanOrEqualTo($this->firstMonth()),
            'previousLabel' => $previousTo->equalTo($previousEnd)
                ? $this->monthName($previousFrom)
                : "1 al {$previousTo->day} de {$this->monthName($previousFrom)}",
            'previousMonth' => $this->monthName($previousFrom),
            'joined' => $now['new'] + $now['returned'],
            'new' => $now['new'],
            'returned' => $now['returned'],
            'lost' => $now['lost']->count(),
            'joinedBefore' => $before['new'] + $before['returned'],
            'lostBefore' => $before['lost']->count(),
            'lostMembers' => $this->lostMembers($now['lost']),
            'renewals' => $movement->renewals($from),
            'renewalsBefore' => $movement->renewals($previousFrom),
            'income' => $this->incomeCents($from, $to),
            'incomeBefore' => $this->incomeCents($previousFrom, $previousTo),
            // Solo tiene sentido mirando el mes en curso.
            'expected' => $isCurrent ? $report->expectedNextMonth() + ['month' => $this->monthName($from->addMonth())] : null,
            'reference' => $isCurrent ? $this->referenceRate($movement, $from) : null,
            'plans' => $report->plansSold($from, $to),
            'plansBefore' => $report->plansSold($previousFrom, $previousTo),
            'hours' => $report->peakHours($from, $to),
            'visitsBefore' => Attendance::query()->whereBetween('fecha_hora', [$previousFrom->startOfDay(), $previousTo->endOfDay()])->count(),
        ];
    }

    /**
     * Importe sin centavos: "$ 1.500".
     *
     * @param  int  $cents  Centavos.
     */
    public function money(int $cents): string
    {
        return '$ '.number_format(round($cents / 100), 0, ',', '.');
    }

    /**
     * Nombre del mes en castellano; con el año si no es el actual.
     */
    public function monthName(CarbonImmutable $month): string
    {
        return $month->locale('es')->translatedFormat($month->isCurrentYear() ? 'F' : 'F \d\e Y');
    }

    /**
     * Promedio para mostrar: "12", "3,5", o vacío si es cero.
     */
    public function average(float $value): string
    {
        // Las celdas sin nadie quedan vacías, para que se vean las otras.
        return $value === 0.0 ? '' : str_replace(',0', '', number_format(max(0.1, $value), 1, ',', ''));
    }

    /**
     * Renovación con la que se estima el mes que viene: la del último mes ya definido.
     *
     * Postcondiciones:
     * - Mira los dos meses anteriores: en el más reciente puede quedar gente a tiempo de renovar.
     * - Devuelve null si ninguno tuvo vencimientos o los dos siguen abiertos.
     *
     * @return array{rate: int, month: string}|null
     */
    private function referenceRate(MemberMovement $movement, CarbonImmutable $month): ?array
    {
        foreach ([1, 2] as $back) {
            $candidate = $month->subMonths($back);
            $renewals = $movement->renewals($candidate);

            // Nadie pendiente: el porcentaje ya no cambia.
            if ($renewals['rate'] !== null && $renewals['pending'] === 0) {
                return ['rate' => $renewals['rate'], 'month' => $this->monthName($candidate)];
            }
        }

        return null;
    }

    /**
     * Cobrado en el período, en centavos: cuotas y kiosco, como en Ingresos.
     *
     * @return array{total: int, fees: int, kiosk: int}
     */
    private function incomeCents(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $report = app(IncomeReport::class);
        $totals = $report->byOriginAndMethod($report->entries($from, $to));

        return [
            'total' => $totals['total']['total'],
            'fees' => $totals[IncomeEntry::CUOTA]['total'],
            'kiosk' => $totals[IncomeEntry::KIOSCO]['total'],
        ];
    }

    /**
     * Quiénes son las bajas, para poder llamarlos.
     *
     * Postcondiciones:
     * - Mantiene el orden. Incluye fichas dadas de baja, sin enlace.
     * - back: ya volvió a pagar. courtesy: hoy puede entrar igual, por cortesía.
     *
     * @param  Collection<int, MembershipTerm>  $terms  Bajas del período.
     * @return list<array{name: string, cel: string|null, due: string, url: string|null, back: bool, courtesy: bool}>
     */
    private function lostMembers(Collection $terms): array
    {
        // Sus fichas, en una sola consulta.
        $clients = Client::withTrashed()->findMany($terms->pluck('clientId'))->keyBy('id');

        return $terms->map(function (MembershipTerm $term) use ($clients): array {
            $client = $clients[$term->clientId];

            return [
                'name' => "{$client->apellido}, {$client->nombre}",
                'cel' => Client::formatCel($client->cel),
                'due' => $term->due->format('d/m/Y'),
                'url' => $client->trashed() ? null : ClientResource::getUrl('view', ['record' => $client]),
                'back' => $term->paidAt !== null,
                'courtesy' => $term->paidAt === null && $client->hasGymAccess(),
            ];
        })->values()->all();
    }
}
