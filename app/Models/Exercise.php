<?php

namespace App\Models;

use App\Enums\MuscleGroupEnum;
use Database\Factories\ExerciseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ejercicio del catálogo (sentadilla, press de banca, plancha...).
 *
 * Tiene un grupo muscular, indicaciones, una foto liviana opcional y un enlace opcional de
 * YouTube: los videos no se suben al servidor. El enlace se guarda siempre en la forma
 * https://www.youtube.com/watch?v=<id>, venga como venga (youtu.be, shorts, embed, celular).
 *
 * Usa baja lógica: uno dado de baja no se ofrece en las rutinas nuevas, pero las viejas lo
 * siguen mostrando.
 */
#[Fillable(['nombre', 'grupo_muscular', 'indicaciones', 'imagen_path', 'video_url'])]
class Exercise extends Model
{
    /** @use HasFactory<ExerciseFactory> */
    use HasFactory, SoftDeletes;

    /** Enlaces de YouTube aceptados: watch?v=, youtu.be/, shorts/, embed/ y live/, con o sin www o m. */
    private const string YOUTUBE_PATTERN = '~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~';

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas.
     *
     * Precondiciones:
     * - Las columnas existen según la migración create_exercises_table.
     *
     * Postcondiciones:
     * - grupo_muscular se lee como MuscleGroupEnum.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Grupo muscular como enum.
            'grupo_muscular' => MuscleGroupEnum::class,
        ];
    }

    /**
     * Normaliza el nombre y el enlace del video antes de guardar.
     *
     * Precondiciones:
     * - Ninguna: Eloquent lo llama una vez al cargar el modelo.
     *
     * Postcondiciones:
     * - Al guardar, el nombre queda sin espacios de más.
     * - Un enlace de YouTube reconocido queda como https://www.youtube.com/watch?v=<id>; vacío
     *   queda en null; uno que no es de YouTube queda tal cual (el formulario no lo deja pasar).
     */
    protected static function booted(): void
    {
        // Antes de cada alta o edición.
        static::saving(function (Exercise $exercise): void {
            // Espacios repetidos o en los bordes, afuera.
            $exercise->nombre = (string) preg_replace('/\s+/', ' ', trim((string) $exercise->nombre));

            // Enlace del video sin espacios en los bordes.
            $url = trim((string) $exercise->video_url);
            // Id del video, si es un enlace de YouTube.
            $id = self::youtubeId($url);
            // Vacío: null; de YouTube: la forma única; otro: como vino.
            $exercise->video_url = $url === '' ? null : ($id !== null ? 'https://www.youtube.com/watch?v='.$id : $url);
        });
    }

    /**
     * Saca el id de un video de un enlace de YouTube.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve el id de 11 caracteres si $url es un enlace de video de YouTube (watch?v=,
     *   youtu.be/, shorts/, embed/ o live/, con o sin https, www o m.); si no, null.
     * - No modifica nada.
     *
     * @param  string|null  $url  Enlace a revisar.
     * @return string|null Id del video o null.
     */
    public static function youtubeId(?string $url): ?string
    {
        // Busca el id con el patrón de enlaces aceptados.
        return preg_match(self::YOUTUBE_PATTERN, trim((string) $url), $matches) === 1 ? $matches[1] : null;
    }

    /**
     * Dirección para insertar el video en una página, sin cookies de seguimiento.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve https://www.youtube-nocookie.com/embed/<id> si el ejercicio tiene un video de
     *   YouTube; si no, null. No modifica nada.
     *
     * @return string|null Dirección del reproductor o null.
     */
    public function videoEmbedUrl(): ?string
    {
        // Id del video guardado.
        $id = self::youtubeId($this->video_url);

        // Reproductor sin cookies, o nada.
        return $id !== null ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }
}
