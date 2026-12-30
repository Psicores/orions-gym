{{--
    Tablero del dueño (ver App\Filament\Pages\OwnerDashboard). Recibe los números del mes y los del
    período con el que se compara, ya calculados. Estilos .orions-owner-* al final.
--}}
<x-filament-panels::page>
    @php
        $balance = $joined - $lost;
        $people = fn (int $count): string => $count === 1 ? '1 socio' : "{$count} socios";
        // Tope de las barras de planes y de los colores de los horarios.
        $topPlan = max([1, ...array_values($plans)]);
        $topHour = $hours['peak']['average'] ?? 1;
    @endphp

    {{-- Mes --}}
    <div class="orions-owner-month">
        <x-filament::icon-button icon="heroicon-o-chevron-left" color="gray" label="Mes anterior" wire:click="move(-1)" :disabled="$isFirst" />
        <h2>{{ $month->locale('es')->translatedFormat('F Y') }}</h2>
        <x-filament::icon-button icon="heroicon-o-chevron-right" color="gray" label="Mes siguiente" wire:click="move(1)" :disabled="$isCurrent" />
        <p>{{ $isCurrent ? 'Hasta hoy, '.$to->format('d/m').'.' : 'Mes completo.' }} Se compara con {{ $previousLabel }}.</p>
    </div>

    {{-- Crece o se achica --}}
    <p class="orions-owner-headline">
        @if ($joined === 0 && $lost === 0)
            Sin altas ni bajas {{ $isCurrent ? 'por ahora' : 'en el mes' }}.
        @elseif ($balance > 0)
            El gimnasio creció: {{ $people($balance) }} más.
        @elseif ($balance < 0)
            El gimnasio se achicó: {{ $people(-$balance) }} menos.
        @else
            El gimnasio quedó igual: entraron tantos socios como se fueron.
        @endif
    </p>

    <div class="orions-owner-cards">
        <div class="orions-owner-card">
            <p>Altas</p>
            <p class="orions-owner-number">{{ $joined }}</p>
            <p>{{ $new }} {{ $new === 1 ? 'nuevo' : 'nuevos' }}, {{ $returned }} que {{ $returned === 1 ? 'volvió' : 'volvieron' }}</p>
            <p class="orions-owner-before">Antes: {{ $joinedBefore }}</p>
        </div>
        <div class="orions-owner-card">
            <p>Bajas</p>
            <p class="orions-owner-number">{{ $lost }}</p>
            <p>Cumplieron {{ \App\Services\Owner\MembershipTerm::GRACE_DAYS }} días vencidos sin pagar</p>
            <p class="orions-owner-before">Antes: {{ $lostBefore }}</p>
        </div>
        <div class="orions-owner-card">
            <p>Renovación</p>
            <p class="orions-owner-number">{{ $renewals['rate'] === null ? '—' : $renewals['rate']."\u{A0}%" }}</p>
            <p>
                @if ($renewals['total'] === 0)
                    No vencía nadie
                @else
                    {{ $renewals['renewed'] }} de {{ $renewals['total'] }} que {{ $renewals['total'] === 1 ? 'vencía' : 'vencían' }} en el mes{{ $renewals['pending'] > 0 ? '; '.$renewals['pending'].' todavía a tiempo' : '' }}
                @endif
            </p>
            <p class="orions-owner-before">
                {{ ucfirst($previousMonth) }}: {{ $renewalsBefore['rate'] === null ? 'sin vencimientos' : $renewalsBefore['rate']."\u{A0}%" }}{{ $renewalsBefore['pending'] > 0 ? ', con '.$renewalsBefore['pending'].' a tiempo' : '' }}
            </p>
        </div>
        <div class="orions-owner-card">
            <p>Cobrado</p>
            <p class="orions-owner-number">{{ $this->money($income['total']) }}</p>
            <p>Cuotas {{ $this->money($income['fees']) }}, kiosco {{ $this->money($income['kiosk']) }}</p>
            <p class="orions-owner-before">Antes: {{ $this->money($incomeBefore['total']) }}</p>
        </div>
    </div>

    {{-- Mes que viene (solo mirando el mes en curso) --}}
    @if ($expected !== null)
        <x-filament::section :heading="'Ingreso esperado de '.$expected['month']" description="Solo cuotas, al precio de hoy. No cuenta el kiosco ni los socios nuevos.">
            @if ($expected['members'] === 0 && $expected['balances'] === 0)
                <p class="orions-owner-note">Todavía no hay cuotas para cobrar ese mes.</p>
            @else
                <p class="orions-owner-number">{{ $this->money($expected['fees'] + $expected['balances']) }}</p>
                <p>
                    Si {{ $expected['members'] === 1 ? 'renueva el socio' : 'renuevan los '.$expected['members'].' socios' }} a {{ $expected['members'] === 1 ? 'quien' : 'quienes' }} les toca{{ $expected['balances'] > 0 ? ' y se cobran '.$this->money($expected['balances']).' de saldos' : '' }}.
                </p>
                @if ($reference !== null)
                    <p>
                        Si renuevan como en {{ $reference['month'] }} ({{ $reference['rate'] }}&nbsp;%):
                        <strong>{{ $this->money((int) round($expected['fees'] * $reference['rate'] / 100) + $expected['balances']) }}</strong>
                    </p>
                @endif
            @endif
        </x-filament::section>
    @endif

    {{-- Quiénes son las bajas --}}
    <x-filament::section heading="Quiénes son las bajas" :description="$lostMembers === [] ? null : 'Vale la pena llamarlos.'">
        @if ($lostMembers === [])
            <p class="orions-owner-note">No hubo bajas en este período.</p>
        @else
            <ul class="orions-owner-people">
                @foreach ($lostMembers as $member)
                    <li>
                        <span>
                            @if ($member['url'])
                                <a href="{{ $member['url'] }}">{{ $member['name'] }}</a>
                            @else
                                {{ $member['name'] }}
                            @endif
                            @if ($member['back'])
                                <x-filament::badge color="success" size="sm">Ya volvió</x-filament::badge>
                            @elseif ($member['courtesy'])
                                <x-filament::badge color="info" size="sm">Entra por cortesía</x-filament::badge>
                            @endif
                        </span>
                        <span class="orions-owner-contact">
                            <span>Venció el {{ $member['due'] }}</span>
                            @if ($member['cel'])
                                <span>{{ $member['cel'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    {{-- Planes --}}
    <x-filament::section heading="Planes más vendidos" description="Meses cobrados de cada plan, entre altas y renovaciones.">
        @if ($plans === [])
            <p class="orions-owner-note">No se cobró ninguna cuota en este período.</p>
        @else
            <ul class="orions-owner-plans">
                @foreach ($plans as $plan => $count)
                    <li>
                        <span>{{ $plan }}</span>
                        <span class="orions-owner-plan-count"><strong>{{ $count }}</strong> · antes {{ $plansBefore[$plan] ?? 0 }}</span>
                        <span class="orions-owner-bar" style="--ancho: {{ round($count * 100 / $topPlan, 1) }}%" aria-hidden="true"></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    {{-- Horarios --}}
    <x-filament::section heading="Horarios pico" description="Cuánta gente entra en cada hora, en promedio, según el QR de ingreso.">
        @if ($hours['peak'] === null)
            <p class="orions-owner-note">No hubo entradas registradas en este período.</p>
        @else
            <p>
                Lo más concurrido: <strong>{{ $this::DAYS[$hours['peak']['day']] }} de {{ $hours['peak']['hour'] }} a {{ $hours['peak']['hour'] + 1 }} h</strong>.
                En total hubo {{ number_format($hours['visits'], 0, ',', '.') }} {{ $hours['visits'] === 1 ? 'entrada' : 'entradas' }}; antes, {{ number_format($visitsBefore, 0, ',', '.') }}.
            </p>
            <table class="orions-owner-hours">
                <thead>
                    <tr>
                        <th scope="col"><span class="fi-sr-only">Hora</span></th>
                        @foreach ($this::DAYS as $day)
                            <th scope="col"><abbr title="{{ $day }}">{{ mb_substr($day, 0, 3) }}</abbr></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($hours['average'] as $hour => $row)
                        <tr>
                            <th scope="row">{{ $hour }} h</th>
                            @foreach ($row as $day => $value)
                                <td @class(['is-'.(int) ceil(min(1, $value / $topHour) * 5) => $value > 0]) title="{{ ucfirst($this::DAYS[$day]) }} de {{ $hour }} a {{ $hour + 1 }} h: {{ $this->average($value) ?: '0' }} en promedio">{{ $this->average($value) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    <p class="orions-owner-note">
        <strong>Alta:</strong> primera cuota de un socio nuevo, o de uno que era baja y volvió.
        <strong>Baja:</strong> {{ \App\Services\Owner\MembershipTerm::GRACE_DAYS }} días vencido sin pagar; los congelados no cuentan.
        <strong>Renovación:</strong> de los que vencían en el mes, los que pagaron otra cuota antes de esos {{ \App\Services\Owner\MembershipTerm::GRACE_DAYS }} días.
    </p>

    <style>
        .orions-owner-month {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.25rem 0.75rem;
        }

        .orions-owner-month h2 {
            min-width: 9.5rem;
            font-size: 1.125rem;
            font-weight: 700;
            text-align: center;
        }

        .orions-owner-month h2::first-letter {
            text-transform: uppercase;
        }

        .orions-owner-month p,
        .orions-owner-note,
        .orions-owner-before {
            color: var(--gray-600);
            font-size: 0.875rem;
        }

        .dark :is(.orions-owner-month p, .orions-owner-note, .orions-owner-before) {
            color: var(--gray-400);
        }

        .orions-owner-headline {
            font-size: 1.25rem;
            font-weight: 700;
        }

        .orions-owner-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
            gap: 1rem;
        }

        .orions-owner-card {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            padding: 1rem 1.25rem;
            border: 1px solid var(--gray-200);
            border-radius: 0.875rem;
            background: #fff;
            font-size: 0.875rem;
        }

        .dark .orions-owner-card {
            border-color: rgb(255 255 255 / 0.1);
            background: var(--gray-900);
        }

        .orions-owner-card p:first-child {
            font-weight: 600;
        }

        /* La comparación queda abajo, a la misma altura en todas. */
        .orions-owner-before {
            margin-top: auto;
            padding-top: 0.25rem;
        }

        .orions-owner-number {
            font-family: 'Anton', 'Bebas Neue', Impact, ui-sans-serif, sans-serif;
            font-size: 1.875rem;
            letter-spacing: 0.02em;
            line-height: 1.3;
        }

        .orions-owner-people li {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 0.125rem 1rem;
            padding-block: 0.5rem;
            border-bottom: 1px solid var(--gray-200);
            font-size: 0.875rem;
        }

        .orions-owner-people li:last-child {
            border-bottom: 0;
        }

        .dark .orions-owner-people li {
            border-bottom-color: rgb(255 255 255 / 0.08);
        }

        .orions-owner-people li > span:first-child {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
        }

        /* Si no entran juntos, el teléfono baja entero al renglón siguiente. */
        .orions-owner-contact {
            display: flex;
            flex-wrap: wrap;
            gap: 0 1rem;
            font-variant-numeric: tabular-nums;
        }

        .orions-owner-contact span {
            white-space: nowrap;
        }

        .orions-owner-people a:hover {
            text-decoration: underline;
        }

        .orions-owner-plans {
            display: grid;
            gap: 0.875rem;
            font-size: 0.875rem;
        }

        .orions-owner-plans li {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 0.25rem 1rem;
        }

        .orions-owner-plan-count {
            font-variant-numeric: tabular-nums;
        }

        /* Barra del plan: el largo sale de --ancho, contra el más vendido. */
        .orions-owner-bar {
            grid-column: 1 / -1;
            width: var(--ancho);
            height: 0.5rem;
            border-radius: 0 0.25rem 0.25rem 0;
            background: var(--primary-600);
        }

        .dark .orions-owner-bar {
            background: var(--primary-400);
        }

        /* Horarios: un solo color, más intenso cuanta más gente. El número está siempre. */
        .orions-owner-hours {
            width: 100%;
            max-width: 44rem;
            margin-top: 1rem;
            border-collapse: separate;
            border-spacing: 2px;
            table-layout: fixed;
            font-size: 0.8125rem;
            font-variant-numeric: tabular-nums;
        }

        .orions-owner-hours th {
            color: var(--gray-600);
            font-weight: 600;
            white-space: nowrap;
        }

        .dark .orions-owner-hours th {
            color: var(--gray-400);
        }

        .orions-owner-hours abbr {
            text-decoration: none;
        }

        .orions-owner-hours td {
            height: 1.75rem;
            border-radius: 0.25rem;
            background: var(--gray-50);
            color: var(--gray-950);
            text-align: center;
        }

        .orions-owner-hours .is-1 { background: var(--primary-100); }
        .orions-owner-hours .is-2 { background: var(--primary-200); }
        .orions-owner-hours .is-3 { background: var(--primary-300); }
        .orions-owner-hours .is-4 { background: var(--primary-400); }
        .orions-owner-hours .is-5 { background: var(--primary-700); color: #fff; }

        /* Modo oscuro: al revés, más claro cuanta más gente. */
        .dark .orions-owner-hours td { background: rgb(255 255 255 / 0.03); color: #fff; }
        .dark .orions-owner-hours .is-1 { background: var(--primary-900); }
        .dark .orions-owner-hours .is-2 { background: var(--primary-800); }
        .dark .orions-owner-hours .is-3 { background: var(--primary-700); }
        .dark .orions-owner-hours .is-4 { background: var(--primary-400); color: var(--gray-950); }
        .dark .orions-owner-hours .is-5 { background: var(--primary-200); color: var(--gray-950); }
    </style>
</x-filament-panels::page>
