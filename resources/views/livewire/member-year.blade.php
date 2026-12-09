{{--
    "Mi año" del portal del socio (ver App\Livewire\MemberYear). Recibe $summary (resumen del año),
    $years (años para elegir), $calendar (los doce meses armados), $gymName, $monthNames,
    $weekdayNames y $share (datos para la imagen que se comparte, ver resources/js/resumen-anual.js).

    Cada cuadradito es un día: pintado si vino, gris si no vino y apenas marcado si todavía no llegó.
--}}
<div>
    <p class="text-sm text-ceniza">Mi año en {{ $gymName }}</p>
    <h1 class="font-display text-5xl leading-tight uppercase tabular-nums">{{ $summary['year'] }}</h1>

    {{-- Selector de año: solo si hay más de uno para mirar. --}}
    @if (count($years) > 1)
        <div role="group" aria-label="Elegir año" class="mt-3 flex flex-wrap gap-2">
            @foreach ($years as $option)
                <button
                    type="button"
                    wire:key="anio-{{ $option }}"
                    wire:click="$set('year', {{ $option }})"
                    aria-pressed="{{ $option === $summary['year'] ? 'true' : 'false' }}"
                    @class([
                        'cursor-pointer rounded-full px-4 py-2 text-sm font-bold tabular-nums transition',
                        'bg-salvia text-carbon' => $option === $summary['year'],
                        'border border-carbon-700 text-ceniza hover:text-niebla' => $option !== $summary['year'],
                    ])
                >
                    {{ $option }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Número grande: ingresos del año. --}}
    <section aria-label="Ingresos del año" class="mt-6 rounded-3xl border border-salvia/40 bg-carbon-800 p-6">
        <p class="flex items-baseline gap-3">
            <span class="font-display text-[6.5rem] leading-none text-salvia-light tabular-nums">{{ $summary['total'] }}</span>
            <span class="font-display text-3xl uppercase">{{ $summary['total'] === 1 ? 'ingreso' : 'ingresos' }}</span>
        </p>

        @if ($summary['total'] > 0)
            <p class="mt-2 text-sm text-ceniza">En {{ $summary['days'] }} {{ $summary['days'] === 1 ? 'día' : 'días' }} distintos.</p>
        @elseif ($summary['year'] === today()->year)
            <p class="mt-3 text-sm text-niebla/90">Todavía no registraste ingresos este año. Cada vez que escanees el QR al llegar, tu año se va llenando.</p>
        @else
            <p class="mt-3 text-sm text-niebla/90">No registraste ingresos en {{ $summary['year'] }}.</p>
        @endif
    </section>

    {{-- Los doce meses: un cuadradito por día, de lunes a domingo. --}}
    <section aria-label="Días en que viniste" class="mt-6 grid grid-cols-3 gap-x-4 gap-y-5">
        @foreach ($calendar as $month)
            <div wire:key="mes-{{ $summary['year'] }}-{{ $month['month'] }}">
                <p class="mb-1.5 text-[0.65rem] font-bold tracking-[0.2em] text-ceniza uppercase">{{ mb_substr($monthNames[$month['month']], 0, 3) }}</p>
                <div
                    role="img"
                    aria-label="{{ $monthNames[$month['month']] }}: {{ $summary['months'][$month['month']] }} {{ $summary['months'][$month['month']] === 1 ? 'ingreso' : 'ingresos' }}"
                    class="grid grid-cols-7 gap-[3px]"
                >
                    {{-- Huecos para que el 1 caiga en su día de la semana. --}}
                    @for ($blank = 0; $blank < $month['blanks']; $blank++)
                        <span aria-hidden="true"></span>
                    @endfor

                    @foreach ($month['days'] as $day)
                        <span
                            aria-hidden="true"
                            title="{{ \Carbon\CarbonImmutable::parse($day['date'])->format('d/m') }}{{ $day['visits'] > 0 ? ': '.$day['visits'].' '.($day['visits'] === 1 ? 'ingreso' : 'ingresos') : '' }}"
                            @class([
                                'aspect-square rounded-[3px]',
                                'bg-salvia' => $day['visits'] > 0,
                                'bg-carbon-700' => $day['visits'] === 0 && ! $day['future'],
                                'border border-carbon-700/70' => $day['visits'] === 0 && $day['future'],
                                'ring-1 ring-oxido' => $day['today'],
                            ])
                        ></span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    {{-- Datos destacados (solo si ya vino alguna vez en el año). --}}
    @if ($summary['total'] > 0)
        <dl class="mt-8 grid grid-cols-2 gap-4 border-t border-carbon-700 pt-6">
            <div>
                <dt class="text-xs tracking-widest text-ceniza uppercase">Mejor mes</dt>
                <dd class="mt-1 font-display text-2xl uppercase">{{ $monthNames[$summary['bestMonth']] }}</dd>
            </div>
            <div>
                <dt class="text-xs tracking-widest text-ceniza uppercase">Día favorito</dt>
                <dd class="mt-1 font-display text-2xl uppercase">{{ $weekdayNames[$summary['favoriteWeekday']] }}</dd>
            </div>
            <div>
                <dt class="text-xs tracking-widest text-ceniza uppercase">Horario habitual</dt>
                <dd class="mt-1 font-display text-2xl tabular-nums">{{ $summary['usualTime'] }}</dd>
            </div>
            <div>
                <dt class="text-xs tracking-widest text-ceniza uppercase">Racha más larga</dt>
                <dd class="mt-1 font-display text-2xl uppercase tabular-nums">{{ $summary['longestWeekStreak'] }} {{ $summary['longestWeekStreak'] === 1 ? 'semana' : 'semanas' }}</dd>
            </div>
        </dl>

        {{-- Compartir: arma una imagen vertical (historia de Instagram) en el celular. --}}
        <div wire:key="compartir-{{ $summary['year'] }}" x-data="resumenAnual(@js($share))" class="mt-8">
            <button
                type="button"
                x-on:click="compartir()"
                x-bind:disabled="preparando"
                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-salvia px-8 py-4 text-sm font-bold tracking-widest text-carbon uppercase transition hover:bg-salvia-light focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-salvia-light disabled:opacity-60"
            >
                <x-heroicon-o-share class="size-5" />
                <span x-text="preparando ? 'Preparando…' : 'Compartir mi año'">Compartir mi año</span>
            </button>
            <p x-show="error" x-text="error" x-cloak class="mt-3 text-center text-sm text-oxido-light"></p>
            <p class="mt-3 text-center text-xs text-ceniza">La imagen lleva tu nombre de pila y tus ingresos. Nada más.</p>
        </div>
    @endif
</div>
