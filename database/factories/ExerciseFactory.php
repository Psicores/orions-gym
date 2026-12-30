<?php

namespace Database\Factories;

use App\Enums\MuscleGroupEnum;
use App\Models\Exercise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exercise>
 */
class ExerciseFactory extends Factory
{
    /**
     * Ejercicio de ejemplo con nombre único, sin foto ni video.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Nombre que no se repite.
            'nombre' => ucfirst(fake()->unique()->words(3, true)),
            // Grupo al azar.
            'grupo_muscular' => fake()->randomElement(MuscleGroupEnum::cases()),
            // Indicaciones cortas.
            'indicaciones' => fake()->sentence(),
        ];
    }

    /**
     * Con un video de YouTube.
     */
    public function withVideo(string $id = 'dQw4w9WgXcQ'): static
    {
        return $this->state(['video_url' => 'https://youtu.be/'.$id]);
    }
}
