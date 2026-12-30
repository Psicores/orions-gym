<?php

namespace App\Models;

use App\Enums\ReviewStatusEnum;
use App\Enums\SiteSectionEnum;
use App\Filament\Pages\SiteReviews;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Opinión que un socio dejó desde su portal. Hay una sola por socio, que puede cambiar o borrar.
 *
 * Nunca sale sola en la página pública: la publica un administrador desde Admin del sitio →
 * Opiniones. Si el socio la cambia, vuelve a quedar para revisar. Es aparte de las que el gimnasio
 * carga a mano, que viven en SiteContent.
 */
#[Fillable([
    'client_id',
    'estrellas',
    'texto',
    'estado',
    'revisada_por_user_id',
    'revisada_at',
])]
class MemberReview extends Model
{
    /** Largo máximo del texto, igual que en las opiniones cargadas a mano. */
    public const int MAX_LENGTH = 300;

    /** Cuántas veces tiene que haber venido un socio para que su portal lo invite a opinar. */
    public const int INVITE_AFTER_VISITS = 8;

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas desde el modelo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Devuelve el mapa "columna => tipo" que Eloquent aplica automáticamente.
        return [
            // Puntaje, de 1 a 5.
            'estrellas' => 'integer',
            // El estado se maneja como enum.
            'estado' => ReviewStatusEnum::class,
            // Momento de la decisión.
            'revisada_at' => 'datetime',
        ];
    }

    /**
     * Socio que la escribió.
     *
     * Postcondiciones:
     * - Devuelve la relación, sin ejecutar la consulta. No incluye a los socios dados de baja: su
     *   opinión deja de mostrarse.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Une member_reviews.client_id con clients.id.
        return $this->belongsTo(Client::class);
    }

    /**
     * Guarda la opinión de un socio.
     *
     * Precondiciones:
     * - $client existe en la base.
     *
     * Postcondiciones:
     * - El socio tiene una sola opinión, con esas estrellas y ese texto (sin espacios en las puntas).
     * - Si es nueva o cambió algo, queda para revisar y deja de verse en la página.
     * - Si la guardó igual que estaba, conserva su estado.
     *
     * @param  Client  $client  Quién opina.
     * @param  int  $stars  De 1 a 5.
     * @param  string  $text  Lo que escribió, de 1 a MAX_LENGTH caracteres.
     * @return self La opinión guardada.
     *
     * @throws InvalidArgumentException Si las estrellas o el texto no son válidos.
     */
    public static function submit(Client $client, int $stars, string $text): self
    {
        // Sin espacios en las puntas.
        $text = trim($text);

        // Fuera de rango no se guarda nada.
        if ($stars < 1 || $stars > 5 || $text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('La opinión necesita de 1 a 5 estrellas y un texto de hasta '.self::MAX_LENGTH.' caracteres.');
        }

        // La que ya tenía, o una nueva.
        $review = self::query()->firstOrNew(['client_id' => $client->getKey()]);
        $review->fill(['estrellas' => $stars, 'texto' => $text]);

        // Algo distinto de lo que se revisó: hay que volver a mirarla.
        if ($review->isDirty(['estrellas', 'texto'])) {
            $review->fill(['estado' => ReviewStatusEnum::Pendiente, 'revisada_por_user_id' => null, 'revisada_at' => null]);
        }

        $review->save();

        return $review;
    }

    /**
     * Anota la decisión de un administrador.
     *
     * Precondiciones:
     * - $status es Publicada o NoPublicada; $user es quien decide.
     * - $version es la que devolvía version() cuando la persona leyó la opinión.
     *
     * Postcondiciones:
     * - Si el texto y las estrellas siguen iguales, queda con ese estado, quién y cuándo, y devuelve true.
     * - Si el socio la cambió mientras tanto, no modifica nada y devuelve false: nadie publica algo
     *   que no leyó.
     *
     * @param  ReviewStatusEnum  $status  Decisión.
     * @param  User  $user  Quién la toma.
     * @param  string  $version  Versión que se leyó.
     * @return bool true si se guardó.
     */
    public function review(ReviewStatusEnum $status, User $user, string $version): bool
    {
        // La cambió después de que se mostró en pantalla.
        if ($version !== $this->version()) {
            return false;
        }

        // Guarda solo si en la base sigue siendo la misma, por si la cambia en este instante.
        return self::query()->whereKey($this->getKey())
            ->where('estrellas', $this->estrellas)->where('texto', $this->texto)
            ->update(['estado' => $status, 'revisada_por_user_id' => $user->getKey(), 'revisada_at' => now()]) === 1;
    }

    /**
     * Huella de lo que dice la opinión: cambia si cambian las estrellas o el texto.
     *
     * @return string La huella.
     */
    public function version(): string
    {
        // Alcanza con distinguir una versión de otra.
        return sha1($this->estrellas.'|'.$this->texto);
    }

    /**
     * Cómo se firma: el nombre y la inicial del apellido ("Lucía F.").
     *
     * Precondiciones:
     * - El socio no está dado de baja (ver client()).
     *
     * @return string La firma.
     */
    public function authorName(): string
    {
        // El apellido completo no se publica nunca.
        return trim($this->client->nombre.' '.Str::upper(Str::substr((string) $this->client->apellido, 0, 1)).'.');
    }

    /**
     * Opiniones que muestra la página pública.
     *
     * Precondiciones:
     * - Existen las tablas member_reviews y site_contents.
     *
     * Postcondiciones:
     * - Primero las publicadas de los socios, de la más nueva a la más vieja, y después las que el
     *   gimnasio cargó a mano, en su orden; hasta SiteReviews::MAX_REVIEWS en total.
     * - Nunca incluye las que faltan revisar, las no publicadas ni las de socios dados de baja.
     *
     * @return list<array{autor: string, texto: string, estrellas: int}>
     */
    public static function forLanding(): array
    {
        // Las que aprobó un administrador.
        $published = self::query()->where('estado', ReviewStatusEnum::Publicada)->whereHas('client')->with('client')
            ->latest('revisada_at')->latest('id')->limit(SiteReviews::MAX_REVIEWS)->get()
            ->map(fn (self $review): array => ['autor' => $review->authorName(), 'texto' => $review->texto, 'estrellas' => $review->estrellas])
            ->all();

        // Atrás, las cargadas a mano.
        return array_slice([...$published, ...SiteContent::dataFor(SiteSectionEnum::Opiniones)['opiniones']], 0, SiteReviews::MAX_REVIEWS);
    }
}
