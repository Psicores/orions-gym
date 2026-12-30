{{--
    Pestaña "Mi progreso" de Rutina (ver App\Livewire\MemberRoutine). Recibe $progress (una fila por
    ejercicio, de App\Services\Routines\LoadProgress) y $recentDays (días hechos en los últimos 30).
    Cada ejercicio se abre para ver todas sus cargas, de la más nueva a la más vieja. Bajar de peso se
    muestra en gris, nunca como algo malo.
--}}
@php
    $kg = fn (float $value): string => str_replace('.', ',', (string) $value).' kg';
    // Cargas que se ven al abrir un ejercicio; las demás, con un botón.
    $visibles = 10;
@endphp
<section aria-label="Mi progreso" class="mt-5">
    <p class="text-ceniza"><strong class="text-niebla">{{ $recentDays }}</strong> {{ $recentDays === 1 ? 'día de rutina hecho' : 'días de rutina hechos' }} en los últimos 30 días.</p>

    @forelse ($progress as $row)
        @php($mejor = max(array_column($row['points'], 1)))
        @php($cargas = array_reverse($row['points']))
        <details wire:key="progreso-{{ $row['exercise']->id }}" wire:ignore.self class="group mt-3 rounded-2xl border border-carbon-700 bg-carbon-800">
            <summary class="flex min-h-16 cursor-pointer list-none items-center gap-3 rounded-2xl p-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-salvia-light [&::-webkit-details-marker]:hidden">
                <span class="min-w-0 flex-1">
                    <span class="block font-bold break-words">{{ $row['exercise']->nombre }}</span>
                    <span class="mt-1 block text-sm">
                        <span class="font-semibold text-salvia-light tabular-nums">{{ $kg($row['last']) }}</span>
                        @if ($row['delta'] != 0)
                            <span @class(['tabular-nums', 'text-salvia-light' => $row['delta'] > 0, 'text-ceniza' => $row['delta'] < 0])>({{ $row['delta'] > 0 ? '+' : '−' }}{{ $kg(abs($row['delta'])) }} desde el {{ $row['points'][0][0]->format('d/m/y') }})</span>
                        @endif
                    </span>
                </span>
                {{-- La línea es un adorno: los números están al abrir. --}}
                @if (count($row['points']) > 1)
                    <svg viewBox="-2 0 84 32" aria-hidden="true" class="h-8 w-20 shrink-0 text-salvia">
                        <polyline points="{{ \App\Services\Routines\LoadProgress::sparkline($row['points'], 80) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                    </svg>
                @endif
                <x-heroicon-o-chevron-down class="size-5 shrink-0 text-ceniza transition group-open:rotate-180" />
            </summary>
            <div x-data="{ todas: false }" class="px-4 pb-3">
                <ul class="divide-y divide-carbon-700">
                    @foreach ($cargas as [$fecha, $carga])
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm" @if ($loop->index >= $visibles) x-show="todas" x-cloak @endif>
                            <span class="text-ceniza">{{ ucfirst(str_replace('.', '', $fecha->translatedFormat('D d/m/y'))) }}</span>
                            <span class="flex items-center gap-2">
                                @if ($carga === $mejor && count($cargas) > 1)
                                    <span class="rounded-full bg-salvia/15 px-2.5 py-0.5 text-xs font-semibold text-salvia-light">Tu mejor marca</span>
                                @endif
                                <strong class="tabular-nums">{{ $kg($carga) }}</strong>
                            </span>
                        </li>
                        {{-- Solo la vez más reciente que la hizo. --}}
                        @php($mejor = $carga === $mejor ? null : $mejor)
                    @endforeach
                </ul>
                @if (count($cargas) > $visibles)
                    <button type="button" x-show="! todas" x-on:click="todas = true" class="mt-1 min-h-11 w-full cursor-pointer rounded-full text-sm font-semibold text-salvia-light focus-visible:outline-2 focus-visible:outline-salvia-light">Ver las {{ count($cargas) - $visibles }} anteriores</button>
                @endif
            </div>
        </details>
    @empty
        <div class="mt-4 rounded-2xl border border-carbon-700 px-5 py-8 text-center">
            <x-heroicon-o-chart-bar class="mx-auto size-10 text-salvia" />
            <p class="mt-3 text-lg font-semibold">Todavía no anotaste cargas.</p>
            <p class="mt-1 text-ceniza">En <strong>Mi rutina</strong>, escribí el peso que usaste en cada ejercicio y tocá <strong>Marcar día como hecho</strong>.</p>
        </div>
    @endforelse
</section>
