<?php

namespace App\Filament\Pages;

use App\Enums\ReviewStatusEnum;
use App\Enums\SiteSectionEnum;
use App\Models\MemberReview;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Pantalla "Opiniones" del panel: las reseñas de socios que la página pública muestra en la cinta
 * "Lo que dicen los socios".
 *
 * Arriba, las que los socios escriben desde su portal, que un administrador publica o no (ver
 * MemberReview). Abajo, las que el gimnasio carga a mano.
 */
class SiteReviews extends SiteSectionPage
{
    // URL en castellano: /admin/opiniones.
    protected static ?string $slug = 'opiniones';

    protected string $view = 'filament.pages.site-reviews';

    /** Cantidad máxima de opiniones: la cinta se vuelve larga y repetitiva con más. */
    public const int MAX_REVIEWS = 20;

    /**
     * Sección que edita: opiniones.
     *
     * @return SiteSectionEnum La sección.
     */
    public static function section(): SiteSectionEnum
    {
        // Reseñas de socios.
        return SiteSectionEnum::Opiniones;
    }

    /**
     * Cuántas opiniones de socios esperan una decisión, para el menú.
     *
     * @return string|null La cantidad, o null si no hay ninguna.
     */
    public static function getNavigationBadge(): ?string
    {
        // Sin los socios dados de baja, igual que la pantalla.
        $pending = MemberReview::query()->where('estado', ReviewStatusEnum::Pendiente)->whereHas('client')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    /**
     * Color de esa cantidad: ámbar, porque espera una decisión.
     */
    public static function getNavigationBadgeColor(): string
    {
        return ReviewStatusEnum::Pendiente->getColor();
    }

    /**
     * Opiniones que los socios dejaron desde su portal, agrupadas por estado.
     *
     * Postcondiciones:
     * - Las que faltan revisar, de la más vieja a la más nueva; las demás, de la última decisión a la
     *   primera. Sin las de socios dados de baja. No modifica nada.
     *
     * @return Collection<string, Collection<int, MemberReview>> Por valor de ReviewStatusEnum.
     */
    public function memberReviews(): Collection
    {
        // Todas juntas: hay una por socio, a lo sumo.
        $reviews = MemberReview::query()->whereHas('client')->with('client')->oldest('updated_at')->oldest('id')->get();

        return $reviews->groupBy(fn (MemberReview $review): string => $review->estado->value)
            // Las ya decididas, al revés.
            ->map(fn (Collection $group, string $status): Collection => $status === ReviewStatusEnum::Pendiente->value ? $group : $group->reverse()->values());
    }

    /**
     * Botón "Publicar" de una opinión.
     */
    public function publishReviewAction(): Action
    {
        return Action::make('publishReview')
            ->label('Publicar')
            ->icon(Heroicon::OutlinedCheck)
            ->action(fn (array $arguments) => $this->decide($arguments, ReviewStatusEnum::Publicada));
    }

    /**
     * Botón "No publicar" de una opinión, o "Sacar del sitio" si ya está publicada.
     */
    public function hideReviewAction(): Action
    {
        return Action::make('hideReview')
            ->label(fn (array $arguments): string => ($arguments['published'] ?? false) ? 'Sacar del sitio' : 'No publicar')
            ->color('gray')
            ->action(fn (array $arguments) => $this->decide($arguments, ReviewStatusEnum::NoPublicada));
    }

    /**
     * Guarda la decisión sobre una opinión y avisa cómo quedó.
     *
     * Precondiciones:
     * - $arguments trae "review" (id) y "version" (la que se leyó en pantalla).
     *
     * Postcondiciones:
     * - Si el socio la borró o la cambió mientras tanto, no guarda nada y lo avisa en ámbar.
     * - Si no, queda con ese estado (ver MemberReview::review()).
     *
     * @param  array<string, mixed>  $arguments  Datos del botón.
     * @param  ReviewStatusEnum  $status  Decisión.
     */
    private function decide(array $arguments, ReviewStatusEnum $status): void
    {
        // Puede no estar más: el socio la puede borrar.
        $review = MemberReview::query()->whereHas('client')->find($arguments['review'] ?? null);

        // Cambió lo que se había leído.
        if (! $review?->review($status, Auth::guard('web')->user(), (string) ($arguments['version'] ?? ''))) {
            Notification::make()->warning()->title('El socio cambió o borró su opinión')->body('Fijate cómo quedó antes de decidir.')->send();

            return;
        }

        // El número del menú cambia en el momento.
        $this->dispatch('refresh-sidebar');

        // Confirmación.
        Notification::make()->success()
            ->title($status === ReviewStatusEnum::Publicada ? 'Opinión publicada' : 'La opinión no se muestra en el sitio')
            ->send();
    }

    /**
     * Campos: la lista de opiniones.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - "opiniones": lista ordenable de hasta MAX_REVIEWS, cada una con quién la escribió, la
     *   cantidad de estrellas (1 a 5, 5 al agregarla) y el texto; los tres obligatorios.
     * - Sin ninguna opinión, tampoco de los socios, el sitio no muestra la sección.
     *
     * @return array<Component> Campos del formulario.
     */
    protected function fields(): array
    {
        // Un solo bloque con la lista.
        return [
            Section::make('Cargadas a mano')
                ->description('Se muestran en el inicio después de las que publicás de los socios, en el orden de esta lista.')
                ->schema([
                    Repeater::make('opiniones')
                        ->hiddenLabel()
                        ->schema([
                            // Quién la escribió.
                            TextInput::make('autor')
                                ->label('Nombre')
                                ->placeholder('Ej.: Lucía F.')
                                ->required()
                                ->maxLength(60),
                            // Puntaje.
                            ToggleButtons::make('estrellas')
                                ->label('Estrellas')
                                ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
                                ->default(5)
                                ->inline()
                                ->required(),
                            // La reseña.
                            Textarea::make('texto')
                                ->label('Opinión')
                                ->rows(3)
                                ->required()
                                ->maxLength(300)
                                ->columnSpanFull(),
                        ])
                        ->columns(2)
                        // Empieza sin filas.
                        ->defaultItems(0)
                        ->addActionLabel('Agregar opinión')
                        // Se reordenan arrastrando y se pueden plegar para ver la lista entera.
                        ->reorderable()
                        ->collapsible()
                        // Cada fila se titula con el nombre.
                        ->itemLabel(fn (array $state): ?string => $state['autor'] ?? null)
                        ->maxItems(self::MAX_REVIEWS),
                ]),
        ];
    }

    /**
     * Limpia las opiniones antes de guardarlas.
     *
     * Precondiciones:
     * - $data es el estado validado del formulario.
     *
     * Postcondiciones:
     * - "opiniones" queda como lista simple en el orden de la pantalla, con los textos sin
     *   espacios en las puntas y las estrellas como número entre 1 y 5.
     *
     * @param  array<string, mixed>  $data  Estado del formulario.
     * @return array{opiniones: list<array{autor: string, texto: string, estrellas: int}>}
     */
    protected function prepareForSaving(array $data): array
    {
        // Contenido listo para guardar.
        return [
            'opiniones' => array_values(array_map(fn (array $opinion): array => [
                // Nombre recortado.
                'autor' => trim((string) $opinion['autor']),
                // Reseña recortada.
                'texto' => trim((string) $opinion['texto']),
                // Puntaje dentro de 1 a 5.
                'estrellas' => max(1, min(5, (int) $opinion['estrellas'])),
            ], $data['opiniones'] ?? [])),
        ];
    }
}
