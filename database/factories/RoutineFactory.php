<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Exercise;
use App\Models\Routine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Routine>
 */
class RoutineFactory extends Factory
{
    /**
     * Plantilla de ejemplo sin días.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Nombre de ejemplo.
            'nombre' => 'Rutina '.fake()->unique()->words(2, true),
            // Objetivo corto.
            'objetivo' => fake()->randomElement(['Fuerza', 'Bajar de peso', 'Hipertrofia', null]),
            // Por defecto, plantilla.
            'es_plantilla' => true,
        ];
    }

    /**
     * Rutina activa de un socio, desde hoy.
     */
    public function forClient(?Client $client = null): static
    {
        return $this->state(fn (): array => [
            'es_plantilla' => false,
            'client_id' => $client?->getKey() ?? Client::factory(),
            'fecha_inicio' => today(),
        ]);
    }

    /**
     * Con días y renglones: $days días, cada uno con $lines ejercicios del catálogo.
     */
    public function withDays(int $days = 3, int $lines = 2): static
    {
        return $this->afterCreating(function (Routine $routine) use ($days, $lines): void {
            // Días A, B, C...
            foreach (range(0, $days - 1) as $index) {
                $day = $routine->days()->create(['nombre' => 'Día '.chr(65 + $index), 'orden' => $index]);

                // Renglones con un ejercicio nuevo cada uno.
                foreach (range(0, $lines - 1) as $order) {
                    $day->lines()->create([
                        'exercise_id' => Exercise::factory()->create()->getKey(),
                        'orden' => $order,
                        'series' => 3,
                        'repeticiones' => '10-12',
                        'descanso' => '60 s',
                    ]);
                }
            }
        });
    }
}
