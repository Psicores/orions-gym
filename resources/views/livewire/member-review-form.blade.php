{{--
    "Tu opinión" en el portal (ver App\Livewire\MemberReviewForm). Recibe $review (la guardada, o null)
    y $firma (cómo se vería su nombre en la página).
--}}
@php
    use App\Enums\ReviewStatusEnum;
    use App\Models\MemberReview;
@endphp

<div>
    <h1 class="font-display text-4xl leading-tight uppercase">Tu opinión</h1>
    <p class="mt-2 text-ceniza">¿Cómo la estás pasando en el gimnasio? Lo que nos digas nos ayuda a mejorar.</p>

    @if ($saved)
        <p role="status" class="mt-5 rounded-2xl border border-salvia/40 bg-salvia/10 px-4 py-3 text-sm">
            <span class="block font-semibold">¡Gracias por tu opinión!</span>
            @if ($review?->estado === ReviewStatusEnum::Pendiente)
                Ya le llegó al gimnasio.
            @endif
        </p>
    @elseif ($review)
        <p class="mt-5 rounded-2xl border border-carbon-700 bg-carbon-800 px-4 py-3 text-sm">
            {{ match ($review->estado) {
                ReviewStatusEnum::Pendiente => 'Ya la recibimos. El gimnasio todavía no la revisó.',
                ReviewStatusEnum::Publicada => 'Está publicada en la página del gimnasio. Si la cambiás, deja de verse hasta que la revisen otra vez.',
                ReviewStatusEnum::NoPublicada => 'El gimnasio la leyó. No está publicada en la página.',
            } }}
        </p>
    @endif

    <form wire:submit="save" class="mt-6 space-y-6">
        <div x-data="{ valor: $wire.entangle('estrellas') }">
            <label for="estrellas" class="text-sm font-semibold">Tu calificación</label>
            {{-- Rango nativo dibujado como estrellas (estilos en app.css). --}}
            <div class="estrellas-marco mt-3">
                <input
                    id="estrellas"
                    type="range"
                    min="0"
                    max="5"
                    step="1"
                    value="{{ $estrellas }}"
                    x-model.number="valor"
                    x-bind:style="{ '--value': valor }"
                    x-bind:aria-valuetext="valor > 0 ? valor + ' de 5 estrellas' : 'Sin calificar'"
                    style="--value: {{ $estrellas }}"
                    @error('estrellas') aria-invalid="true" aria-describedby="estrellas-error" @enderror
                    class="estrellas"
                >
            </div>
            @error('estrellas')
                <p id="estrellas-error" class="mt-2 text-sm text-oxido-light">{{ $message }}</p>
            @enderror
        </div>

        <div x-data>
            <label for="texto" class="text-sm font-semibold">Contanos tu experiencia</label>
            <textarea
                id="texto"
                wire:model="texto"
                maxlength="{{ MemberReview::MAX_LENGTH }}"
                rows="4"
                aria-describedby="texto-ayuda @error('texto') texto-error @enderror"
                @error('texto') aria-invalid="true" @enderror
                class="mt-2 field-sizing-content max-h-[12lh] min-h-[5lh] w-full rounded-xl border border-carbon-700 bg-carbon-800 px-4 py-3.5 text-base text-niebla placeholder:text-ceniza/60 focus:border-salvia focus:ring-2 focus:ring-salvia/40 focus:outline-none"
            ></textarea>
            <p id="texto-ayuda" class="mt-1 text-sm text-ceniza">Hasta {{ MemberReview::MAX_LENGTH }} caracteres. <span x-text="$wire.texto.length ? 'Llevás ' + $wire.texto.length + '.' : ''"></span></p>
            @error('texto')
                <p id="texto-error" class="mt-1 text-sm text-oxido-light">{{ $message }}</p>
            @enderror
        </div>

        <p class="rounded-2xl border border-carbon-700 px-4 py-3 text-sm text-ceniza">
            La lee el gimnasio, que puede publicarla en su página firmada como <strong class="text-niebla">{{ $firma }}</strong> Podés cambiarla o borrarla cuando quieras.
        </p>

        <button
            type="submit"
            wire:loading.attr="disabled"
            class="w-full cursor-pointer rounded-full bg-salvia px-8 py-4 text-sm font-bold tracking-widest text-carbon uppercase transition hover:bg-salvia-light focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-salvia-light disabled:opacity-60"
        >
            {{ $review ? 'Guardar cambios' : 'Enviar mi opinión' }}
        </button>

        @if ($review)
            <button
                type="button"
                wire:click="delete"
                wire:confirm="¿Borrar tu opinión?"
                wire:loading.attr="disabled"
                class="min-h-11 w-full cursor-pointer rounded-full text-sm font-semibold text-ceniza transition hover:text-niebla focus-visible:outline-2 focus-visible:outline-salvia-light"
            >
                Borrar mi opinión
            </button>
        @endif
    </form>
</div>
