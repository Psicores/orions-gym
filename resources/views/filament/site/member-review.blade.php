{{-- Una opinión de un socio con sus botones (ver filament/pages/site-reviews). Recibe $review, con su socio cargado. --}}
@php
    $publicada = $review->estado === \App\Enums\ReviewStatusEnum::Publicada;
    // La versión que se está leyendo: si el socio la cambia, el botón no la publica sin releerla.
    $datos = ['review' => $review->id, 'version' => $review->version(), 'published' => $publicada];
@endphp
<article class="orions-opinion" wire:key="opinion-{{ $review->id }}-{{ $review->version() }}">
    <div class="orions-opinion-texto">
        <p>
            <strong>{{ $review->authorName() }}</strong>
            <span class="orions-opinion-estrellas" role="img" aria-label="{{ $review->estrellas }} de 5 estrellas">{{ str_repeat('★', $review->estrellas) }}<span>{{ str_repeat('★', 5 - $review->estrellas) }}</span></span>
            <span class="orions-opinion-fecha">{{ $review->updated_at->format('d/m/Y') }}</span>
        </p>
        <p>{{ $review->texto }}</p>
    </div>
    <div class="orions-opinion-botones">
        @unless ($publicada)
            {{ ($this->publishReviewAction)($datos) }}
        @endunless
        @if ($review->estado !== \App\Enums\ReviewStatusEnum::NoPublicada)
            {{ ($this->hideReviewAction)($datos) }}
        @endif
    </div>
</article>
