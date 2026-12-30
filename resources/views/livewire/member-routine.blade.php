{{--
    Mi rutina (ver App\Livewire\MemberRoutine). Recibe $routine (la activa, o null), $current (el
    día a mostrar), $doneToday (si ya lo marcó hoy) y $lastLoads (última carga por ejercicio). Pensada para el celular en el gimnasio: letra grande, un ejercicio debajo del
    otro y nada que se desplace de costado. El video de YouTube se inserta recién cuando el socio
    toca "Ver video" (sin cookies: youtube-nocookie.com, permitido en la CSP).
    Con $progress (no null) muestra la pestaña "Mi progreso" en lugar de la rutina.
--}}
<div>
    <h1 class="font-display text-4xl leading-tight uppercase">Rutina</h1>

    <div role="tablist" aria-label="Rutina" class="mt-5 grid grid-cols-2 rounded-full border border-carbon-700 bg-carbon-800 p-1">
        @foreach (['rutina' => 'Mi rutina', 'progreso' => 'Mi progreso'] as $clave => $texto)
            @php($activa = ($progress !== null) === ($clave === 'progreso'))
            <button
                type="button"
                role="tab"
                wire:click="$set('tab', '{{ $clave }}')"
                aria-selected="{{ $activa ? 'true' : 'false' }}"
                @class(['cursor-pointer rounded-full px-4 py-2.5 text-sm font-bold tracking-wide transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-salvia-light', 'bg-salvia text-carbon' => $activa, 'text-ceniza hover:text-niebla' => ! $activa])
            >
                {{ $texto }}
            </button>
        @endforeach
    </div>

    @if ($progress !== null)
        @include('partials.member-load-progress')
    @elseif ($routine === null)
        <div class="mt-6 rounded-2xl border border-carbon-700 px-5 py-8 text-center">
            <x-heroicon-o-clipboard-document-list class="mx-auto size-10 text-salvia" />
            <p class="mt-3 text-lg font-semibold">Todavía no tenés una rutina.</p>
            <p class="mt-1 text-ceniza">Pedísela a un profe en recepción y te aparece acá.</p>
        </div>
    @else
        <p class="mt-5 text-lg font-semibold text-salvia-light">{{ $routine->nombre }}</p>
        @if (filled($routine->objetivo))
            <p class="text-ceniza">Objetivo: {{ $routine->objetivo }}</p>
        @endif
        @if (filled($routine->notas))
            <p class="mt-3 rounded-2xl bg-carbon-800 px-4 py-3 text-sm whitespace-pre-line text-niebla">{{ $routine->notas }}</p>
        @endif

        {{-- Días: botones que bajan de renglón si no entran. --}}
        @if ($routine->days->count() > 1)
            <div role="tablist" aria-label="Días de la rutina" class="mt-5 flex flex-wrap gap-2">
                @foreach ($routine->days as $day)
                    <button
                        type="button"
                        role="tab"
                        wire:key="dia-{{ $day->id }}"
                        wire:click="selectDay({{ $day->id }})"
                        aria-selected="{{ $current?->is($day) ? 'true' : 'false' }}"
                        @class([
                            'cursor-pointer rounded-full border px-4 py-2 text-sm font-bold tracking-wide transition',
                            'border-salvia bg-salvia text-carbon' => $current?->is($day),
                            'border-carbon-700 text-ceniza hover:text-niebla' => ! $current?->is($day),
                        ])
                    >
                        {{ $day->nombre }}
                    </button>
                @endforeach
            </div>
        @endif

        @if ($current)
            <section class="mt-5" aria-label="{{ $current->nombre }}">
                <h2 class="font-display text-2xl uppercase">{{ $current->nombre }}</h2>

                @forelse ($current->lines as $line)
                    <article wire:key="renglon-{{ $line->id }}" x-data="{ video: false }" class="mt-4 rounded-2xl border border-carbon-700 bg-carbon-800 p-4">
                        <div class="flex gap-4">
                            @if ($line->exercise->imagen_path)
                                <img
                                    src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($line->exercise->imagen_path) }}"
                                    alt=""
                                    loading="lazy"
                                    class="size-20 shrink-0 rounded-xl bg-carbon-700 object-cover"
                                >
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ceniza">{{ $loop->iteration }}.</p>
                                <h3 class="text-lg leading-snug font-bold break-words">{{ $line->exercise->nombre }}</h3>
                                @if ($line->series || $line->repeticiones)
                                    <p class="mt-1 font-display text-3xl text-salvia-light tabular-nums">
                                        {{ $line->series ? $line->series.' × ' : '' }}{{ $line->repeticiones ?? '' }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        @if ($line->descanso || $line->carga)
                            <dl class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                                @if ($line->descanso)
                                    <div class="flex gap-1"><dt class="text-ceniza">Descanso:</dt><dd class="font-semibold">{{ $line->descanso }}</dd></div>
                                @endif
                                @if ($line->carga)
                                    <div class="flex gap-1"><dt class="text-ceniza">Carga:</dt><dd class="font-semibold">{{ $line->carga }}</dd></div>
                                @endif
                            </dl>
                        @endif

                        @if (filled($line->nota))
                            <p class="mt-2 text-sm text-oxido-light">{{ $line->nota }}</p>
                        @endif

                        @if (filled($line->exercise->indicaciones))
                            <details class="mt-3 text-sm">
                                <summary class="cursor-pointer font-semibold text-ceniza">Cómo se hace</summary>
                                <p class="mt-1 whitespace-pre-line text-niebla">{{ $line->exercise->indicaciones }}</p>
                            </details>
                        @endif

                        {{-- Carga que usó hoy, para ver el progreso. --}}
                        <label class="mt-3 flex items-center gap-3 text-sm">
                            <span class="text-ceniza">Carga de hoy</span>
                            <span class="flex items-center rounded-xl border border-carbon-700 bg-carbon focus-within:border-salvia">
                                <input
                                    type="text"
                                    inputmode="decimal"
                                    wire:model="loads.{{ $line->id }}"
                                    placeholder="—"
                                    aria-label="Carga de hoy en kg: {{ $line->exercise->nombre }}"
                                    class="w-20 bg-transparent px-3 py-2 text-base font-semibold text-niebla tabular-nums outline-none placeholder:text-ceniza"
                                >
                                <span class="pe-3 text-ceniza">kg</span>
                            </span>
                        </label>
                        @isset($lastLoads[$line->exercise_id])
                            <p class="mt-1 text-xs text-ceniza">La última vez: {{ str_replace('.', ',', (string) $lastLoads[$line->exercise_id]) }} kg</p>
                        @endisset

                        @if ($embed = $line->exercise->videoEmbedUrl())
                            <button
                                type="button"
                                x-show="! video"
                                @click="video = true"
                                class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-full border border-salvia px-4 py-2 text-sm font-bold text-salvia-light"
                            >
                                <x-heroicon-o-play-circle class="size-5" />
                                Ver video
                            </button>
                            <template x-if="video">
                                <iframe
                                    src="{{ $embed }}?autoplay=1&rel=0"
                                    title="Video: {{ $line->exercise->nombre }}"
                                    allow="autoplay; encrypted-media; picture-in-picture"
                                    allowfullscreen
                                    class="mt-3 aspect-video w-full rounded-xl"
                                ></iframe>
                            </template>
                        @endif
                    </article>
                @empty
                    <p class="mt-4 rounded-2xl border border-carbon-700 px-5 py-8 text-center text-ceniza">Este día todavía no tiene ejercicios.</p>
                @endforelse

                {{-- Cierre del día: marca que lo hizo (y guarda las cargas). --}}
                @if ($current->lines->isNotEmpty())
                    <div class="mt-6">
                        @error('loads')
                            <p class="mb-3 rounded-2xl bg-oxido/15 px-4 py-3 text-sm font-semibold text-oxido-light">{{ $message }}</p>
                        @enderror

                        @if ($doneToday)
                            <p class="mb-3 flex items-center gap-2 rounded-2xl bg-salvia/15 px-4 py-3 font-semibold text-salvia-light">
                                <x-heroicon-o-check-circle class="size-6 shrink-0" />
                                ¡{{ $current->nombre }} hecho hoy!
                            </p>
                        @endif

                        <button
                            type="button"
                            wire:click="markDone({{ $current->id }})"
                            wire:loading.attr="disabled"
                            @class([
                                'w-full cursor-pointer rounded-full px-6 py-4 text-base font-bold tracking-wide transition disabled:opacity-60',
                                'bg-salvia text-carbon hover:bg-salvia-light' => ! $doneToday,
                                'border border-salvia text-salvia-light' => $doneToday,
                            ])
                        >
                            {{ $doneToday ? 'Guardar cambios de las cargas' : 'Marcar día como hecho' }}
                        </button>
                    </div>
                @endif
            </section>
        @endif
    @endif
</div>
