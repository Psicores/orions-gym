{{--
    Pantalla "Opiniones" (ver App\Filament\Pages\SiteReviews): arriba, las que los socios escriben
    desde su portal, para publicar o no; abajo, el formulario de las cargadas a mano.
--}}
@php
    use App\Enums\ReviewStatusEnum;

    $porEstado = $this->memberReviews();
    $pendientes = $porEstado->get(ReviewStatusEnum::Pendiente->value, collect());
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Para revisar ({{ $pendientes->count() }})</x-slot>
        <x-slot name="description">Las escriben los socios desde su portal, en Mi cuenta → Dejar mi opinión. Ninguna sale en el sitio hasta que la publiques.</x-slot>

        @forelse ($pendientes as $review)
            @include('filament.site.member-review')
        @empty
            <p class="orions-opinion-vacia">No hay opiniones nuevas.</p>
        @endforelse
    </x-filament::section>

    @foreach ([ReviewStatusEnum::Publicada->value => 'De socios, publicadas', ReviewStatusEnum::NoPublicada->value => 'De socios, no publicadas'] as $estado => $titulo)
        @if ($porEstado->has($estado))
            <x-filament::section collapsible collapsed wire:key="opiniones-{{ $estado }}">
                <x-slot name="heading">{{ $titulo }} ({{ $porEstado[$estado]->count() }})</x-slot>

                @foreach ($porEstado[$estado] as $review)
                    @include('filament.site.member-review')
                @endforeach
            </x-filament::section>
        @endif
    @endforeach

    {{ $this->form }}
</x-filament-panels::page>
