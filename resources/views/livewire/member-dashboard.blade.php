{{--
    Inicio del portal del socio (ver App\Livewire\MemberDashboard).
    Recibe $client, $membership (la membresía vigente con su plan, o null), $certificateNotice
    (aviso del certificado de salud, o null), $announcements (los anuncios vigentes que el socio
    todavía no cerró), $yearVisits (ingresos del año, para la tarjeta que lleva a "Mi año"),
    $reviewVisits (cuántas veces vino, si hay que invitarlo a opinar; si no, null) y
    $holidayOpenings (próximas aperturas en feriado a las que está invitado).
--}}
@php
    use App\Enums\MembershipStatusEnum;

    // Colores de la tarjeta según el estado: verde salvia si puede entrar, naranja óxido si está en pausa.
    $colores = match ($membership?->estado) {
        MembershipStatusEnum::Entrenando, MembershipStatusEnum::ActivoFlex => [
            'borde' => 'border-salvia/40',
            'estado' => 'bg-salvia/15 text-salvia-light',
            'numero' => 'text-salvia-light',
        ],
        MembershipStatusEnum::EnPausa => [
            'borde' => 'border-oxido/50',
            'estado' => 'bg-oxido/15 text-oxido',
            'numero' => 'text-oxido',
        ],
        default => [
            'borde' => 'border-carbon-700',
            'estado' => 'bg-carbon-700 text-ceniza',
            'numero' => 'text-ceniza',
        ],
    };

    // Congelada: qué día vuelve.
    $vuelta = $membership?->estado === MembershipStatusEnum::Congelada ? $membership->activeFreeze?->hasta_previsto : null;
    // Días que faltan para el vencimiento (negativo si ya pasó).
    $diasRestantes = $membership ? (int) today()->diffInDays($membership->fecha_vencimiento, false) : null;
    // Un plan libre (999 créditos) no tiene un número que mostrar.
    $esPaseLibre = $membership && $membership->plan->creditos_otorgados >= 999;
@endphp

<div>
    {{-- Termómetro de ocupación: qué tan lleno está el gimnasio ahora (se actualiza solo). --}}
    <livewire:gym-occupancy-meter />

    <p class="text-sm text-ceniza">Hola,</p>
    <h1 class="font-display text-4xl leading-tight uppercase">{{ $client->nombre }}</h1>

    {{-- Sin un celular válido no le podemos avisar nada: se lo pide, sin bloquear el portal. --}}
    @unless ($client->hasValidCel())
        <a href="{{ route('member.account') }}#celular" wire:navigate class="mt-5 flex items-center gap-3 rounded-2xl border border-oxido/50 bg-oxido/10 px-4 py-3 text-sm text-niebla transition hover:bg-oxido/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-oxido">
            <x-heroicon-o-device-phone-mobile class="size-6 shrink-0 text-oxido" />
            <span class="flex-1">
                <span class="block font-semibold">Completá tu celular</span>
                <span class="block text-ceniza">Así te podemos avisar de tu cuota y tus créditos.</span>
            </span>
            <x-heroicon-o-chevron-right class="size-5 shrink-0 text-ceniza" />
        </a>
    @endunless

    {{-- Certificado de salud vencido o por vencer: solo avisa, no bloquea el ingreso. Ámbar, nunca rojo. --}}
    @if ($certificateNotice)
        <div class="mt-5 flex items-center gap-3 rounded-2xl border border-oxido/50 bg-oxido/10 px-4 py-3 text-sm text-niebla">
            <x-heroicon-o-document-text class="size-6 shrink-0 text-oxido" />
            <span class="flex-1">
                <span class="block font-semibold">Tu certificado de salud</span>
                <span class="block text-ceniza">{{ $certificateNotice }}</span>
            </span>
        </div>
    @endif

    {{-- Feriados en que abre solo para invitados: lo ve nada más que quien está en la lista de ese día. --}}
    @foreach ($holidayOpenings as $opening)
        <section wire:key="apertura-{{ $opening->id }}" aria-label="Apertura en feriado" class="mt-5 flex gap-3 rounded-2xl border border-salvia/40 bg-salvia/15 px-4 py-3 text-sm text-niebla">
            <x-heroicon-o-key class="size-6 shrink-0 text-salvia-light" />
            <span class="flex-1">
                <span class="block font-semibold">Abrimos el {{ $opening->dayLabel() }}, de {{ $opening->desde }} a {{ $opening->hasta }}</span>
                <span class="block text-ceniza">Es feriado y abrimos solo para invitados: estás en la lista. Ese día no hace falta registrar el ingreso.</span>
                @if (filled($opening->nota))
                    <span class="mt-1 block">{{ $opening->nota }}</span>
                @endif
            </span>
        </section>
    @endforeach

    {{-- Anuncios del gimnasio: cada socio los puede cerrar y no le vuelven a aparecer. --}}
    @if ($announcements->isNotEmpty())
        <section aria-label="Anuncios" class="mt-6 space-y-4">
            @foreach ($announcements as $announcement)
                <article wire:key="anuncio-{{ $announcement->id }}" class="relative overflow-hidden rounded-3xl border border-oxido/40 bg-carbon-800">
                    <button
                        type="button"
                        wire:click="dismissAnnouncement({{ $announcement->id }})"
                        wire:loading.attr="disabled"
                        aria-label="Cerrar el anuncio: {{ $announcement->titulo }}"
                        class="absolute top-3 right-3 z-10 flex size-9 cursor-pointer items-center justify-center rounded-full bg-carbon/80 text-niebla backdrop-blur transition hover:bg-carbon hover:text-oxido-light focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-oxido"
                    >
                        <x-heroicon-o-x-mark class="size-5" />
                    </button>

                    @if ($announcement->imageUrl())
                        <img src="{{ $announcement->imageUrl() }}" alt="" loading="lazy" class="max-h-72 w-full object-cover">
                    @endif

                    <div class="p-5 @unless ($announcement->imageUrl()) pr-14 @endunless">
                        <p class="text-[0.65rem] font-bold tracking-[0.3em] text-oxido uppercase">Novedad</p>
                        <h2 class="mt-1 font-display text-2xl leading-tight uppercase">{{ $announcement->titulo }}</h2>

                        @if ($announcement->safeContent())
                            <div class="mt-3 space-y-2 text-sm leading-relaxed text-niebla/90 [&_a]:text-salvia-light [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5">
                                {{ $announcement->safeContent() }}
                            </div>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @if ($membership)
        <section aria-label="Mi membresía" class="mt-6 rounded-3xl border {{ $colores['borde'] }} bg-carbon-800 p-6 text-center">
            <p class="inline-flex rounded-full px-4 py-1.5 text-xs font-bold tracking-[0.25em] uppercase {{ $colores['estado'] }}">
                {{ $membership->estado->getLabel() }}
            </p>

            <p class="mt-6 font-display text-[7rem] leading-none tabular-nums {{ $colores['numero'] }}">
                {{ $esPaseLibre ? '∞' : $membership->creditos_disponibles }}
            </p>
            <p class="mt-2 text-sm font-semibold tracking-widest text-ceniza uppercase">
                {{ $esPaseLibre ? 'Pase libre' : 'Créditos disponibles' }}
            </p>
            {{-- Si pagó el mes que viene, cuándo se reinician los créditos. --}}
            @if ($membership->creditsResetNotice())
                <p class="mt-2 text-sm text-ceniza">{{ $membership->creditsResetNotice() }}</p>
            @endif

            <dl class="mt-8 grid grid-cols-2 gap-4 border-t border-carbon-700 pt-5 text-left">
                <div>
                    <dt class="text-xs tracking-widest text-ceniza uppercase">Plan</dt>
                    <dd class="mt-1 font-semibold">{{ $membership->plan->nombre }}</dd>
                </div>
                <div class="text-right">
                    <dt class="text-xs tracking-widest text-ceniza uppercase">{{ $vuelta ? 'Volvés el' : 'Vence' }}</dt>
                    <dd class="mt-1 font-semibold tabular-nums">{{ ($vuelta ?? $membership->fecha_vencimiento)->format('d/m/Y') }}</dd>
                </div>
            </dl>

            <p class="mt-4 text-sm text-ceniza">
                @if ($vuelta)
                    Tu membresía está congelada hasta el {{ $vuelta->format('d/m') }}. No perdés días ni clases: al volver, tu vencimiento se corre.
                @elseif ($diasRestantes > 1)
                    Te quedan {{ $diasRestantes }} días.
                @elseif ($diasRestantes === 1)
                    Vence mañana.
                @elseif ($diasRestantes === 0)
                    Vence hoy.
                @else
                    Venció. Pasá por recepción para renovarla.
                @endif
            </p>
        </section>

        {{-- Si pagó la cuota en partes, lo que le falta y para cuándo quedó. No le impide entrar. --}}
        @if ($client->pendingBalance() !== null)
            <p class="mt-4 rounded-2xl border border-oxido/40 bg-oxido/10 px-4 py-3 text-sm text-niebla">
                Te queda un saldo de <span class="font-semibold">$ {{ number_format((float) $client->pendingBalance(), 2, ',', '.') }}</span> de tu cuota{{ $client->owingMemberships->first()?->saldo_vence ? ', para el '.$client->owingMemberships->first()->saldo_vence->format('d/m/Y') : '' }}.
            </p>
        @endif

        @if ($membership->estado === MembershipStatusEnum::EnPausa)
            <p class="mt-4 rounded-2xl border border-oxido/40 bg-oxido/10 px-4 py-3 text-sm text-niebla">
                Tu membresía está en pausa. Pasá por recepción para reactivarla.
            </p>
        @endif
    @else
        <section aria-label="Mi membresía" class="mt-6 rounded-3xl border border-carbon-700 bg-carbon-800 p-8 text-center">
            <p class="inline-flex rounded-full bg-carbon-700 px-4 py-1.5 text-xs font-bold tracking-[0.25em] text-ceniza uppercase">
                Sin membresía vigente
            </p>
            <p class="mt-5 text-niebla/90">Pasá por recepción para elegir tu plan y empezar a entrenar.</p>
        </section>
    @endif

    {{-- Invitación a opinar, después de varias visitas. Si la cierra, no vuelve. Tocar una estrella abre la pantalla con esa nota puesta. --}}
    @if ($reviewVisits)
        <section aria-labelledby="titulo-invitacion" class="relative mt-5 rounded-2xl border border-carbon-700 bg-carbon-800 p-4">
            <button
                type="button"
                wire:click="dismissReviewInvite"
                wire:loading.attr="disabled"
                aria-label="Cerrar y no volver a preguntar"
                class="absolute top-1 right-1 flex size-11 cursor-pointer items-center justify-center rounded-full text-ceniza transition hover:text-niebla focus-visible:outline-2 focus-visible:outline-salvia-light"
            >
                <x-heroicon-o-x-mark class="size-5" />
            </button>
            <h2 id="titulo-invitacion" class="pr-10 font-semibold">¿Cómo la estás pasando?</h2>
            <p class="mt-0.5 pr-10 text-sm text-ceniza">Ya viniste {{ $reviewVisits }} veces. Contanos tu experiencia.</p>
            <div class="mt-2 -ml-2 flex">
                @foreach (range(1, 5) as $estrella)
                    <a
                        href="{{ route('member.review', ['estrellas' => $estrella]) }}"
                        wire:navigate
                        aria-label="Calificar con {{ $estrella }} de 5 estrellas"
                        class="flex size-12 items-center justify-center rounded-full text-oxido transition hover:text-oxido-light focus-visible:outline-2 focus-visible:outline-salvia-light"
                    >
                        <x-heroicon-o-star class="size-8" />
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- "Mi año": cuántas veces vino en el año; lleva al calendario y a la imagen para compartir. --}}
    <a href="{{ route('member.year') }}" wire:navigate class="mt-6 flex items-center gap-4 rounded-3xl border border-carbon-700 bg-carbon-800 px-5 py-4 transition hover:border-salvia/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-salvia-light">
        <span class="font-display text-5xl leading-none text-salvia-light tabular-nums">{{ $yearVisits }}</span>
        <span class="flex-1">
            <span class="block font-semibold">Mi {{ today()->year }}</span>
            <span class="block text-sm text-ceniza">{{ $yearVisits === 1 ? 'ingreso' : 'ingresos' }} en el año. Mirá tu calendario y compartilo.</span>
        </span>
        <x-heroicon-o-chevron-right class="size-5 shrink-0 text-ceniza" />
    </a>

</div>
