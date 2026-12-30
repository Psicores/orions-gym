<?php

namespace Database\Seeders;

use App\Enums\MuscleGroupEnum;
use App\Models\Exercise;
use Illuminate\Database\Seeder;

/**
 * Catálogo base de ejercicios comunes, para no arrancar de cero.
 *
 * Son ejercicios reales, no datos de ejemplo: quedan aunque se borren los datos de demostración.
 * Sin foto ni video: cada gimnasio los agrega desde el panel.
 */
class ExerciseSeeder extends Seeder
{
    /**
     * Ejercicios base: [nombre, grupo muscular, indicaciones].
     *
     * @var list<array{string, MuscleGroupEnum, string}>
     */
    private const array EXERCISES = [
        ['Sentadilla', MuscleGroupEnum::Piernas, 'Pies al ancho de los hombros, espalda recta; bajá hasta que los muslos queden paralelos al piso.'],
        ['Prensa de piernas', MuscleGroupEnum::Piernas, 'Pies en el centro de la plataforma; no despegues la cadera del respaldo al bajar.'],
        ['Estocadas', MuscleGroupEnum::Piernas, 'Paso largo; la rodilla de atrás baja cerca del piso y la de adelante no pasa la punta del pie.'],
        ['Sillón de cuádriceps', MuscleGroupEnum::Piernas, 'Extendé las piernas sin trabar las rodillas y bajá despacio.'],
        ['Camilla de isquiotibiales', MuscleGroupEnum::Piernas, 'Cadera pegada a la camilla; flexioná sin despegarla.'],
        ['Gemelos de pie', MuscleGroupEnum::Piernas, 'Subí en puntas de pie y bajá hasta estirar el talón.'],
        ['Peso muerto rumano', MuscleGroupEnum::Gluteos, 'Rodillas apenas flexionadas; bajá la barra pegada a las piernas llevando la cadera atrás.'],
        ['Hip thrust', MuscleGroupEnum::Gluteos, 'Espalda apoyada en el banco; empujá con los talones y apretá los glúteos arriba.'],
        ['Patada de glúteo en polea', MuscleGroupEnum::Gluteos, 'Tronco firme; llevá la pierna atrás sin arquear la espalda.'],
        ['Press de banca', MuscleGroupEnum::Pecho, 'Escápulas juntas y pies firmes; bajá la barra al pecho y empujá sin rebotar.'],
        ['Press inclinado con mancuernas', MuscleGroupEnum::Pecho, 'Banco a 30–45°; bajá las mancuernas a los costados del pecho.'],
        ['Aperturas con mancuernas', MuscleGroupEnum::Pecho, 'Codos apenas flexionados; abrí hasta sentir el estiramiento del pecho.'],
        ['Flexiones de brazos', MuscleGroupEnum::Pecho, 'Cuerpo en línea recta; bajá el pecho cerca del piso.'],
        ['Dominadas', MuscleGroupEnum::Espalda, 'Agarre un poco más ancho que los hombros; subí hasta pasar el mentón por la barra.'],
        ['Jalón al pecho', MuscleGroupEnum::Espalda, 'Pecho arriba; llevá la barra hasta la parte alta del pecho con los codos hacia abajo.'],
        ['Remo con barra', MuscleGroupEnum::Espalda, 'Tronco inclinado y espalda recta; llevá la barra al ombligo.'],
        ['Remo con mancuerna', MuscleGroupEnum::Espalda, 'Una mano y una rodilla en el banco; llevá el codo atrás pegado al cuerpo.'],
        ['Remo sentado en polea', MuscleGroupEnum::Espalda, 'Espalda recta; tirá hacia el abdomen juntando las escápulas.'],
        ['Press militar', MuscleGroupEnum::Hombros, 'Abdomen firme; empujá la barra por encima de la cabeza sin arquear la espalda.'],
        ['Elevaciones laterales', MuscleGroupEnum::Hombros, 'Subí las mancuernas hasta la altura de los hombros con los codos apenas flexionados.'],
        ['Pájaros', MuscleGroupEnum::Hombros, 'Tronco inclinado; abrí los brazos hacia los costados apretando la parte de atrás del hombro.'],
        ['Curl de bíceps con barra', MuscleGroupEnum::Biceps, 'Codos pegados al cuerpo; subí sin balancear el tronco.'],
        ['Curl martillo', MuscleGroupEnum::Biceps, 'Palmas enfrentadas; subí las mancuernas alternando.'],
        ['Extensión de tríceps en polea', MuscleGroupEnum::Triceps, 'Codos quietos al costado del cuerpo; extendé hasta abajo.'],
        ['Fondos en paralelas', MuscleGroupEnum::Triceps, 'Tronco derecho; bajá hasta que los codos formen un ángulo recto.'],
        ['Press francés', MuscleGroupEnum::Triceps, 'Acostado, codos apuntando al techo; bajá la barra hacia la frente.'],
        ['Plancha', MuscleGroupEnum::Abdominales, 'Antebrazos en el piso y cuerpo en línea recta; no dejes caer la cadera.'],
        ['Abdominales crunch', MuscleGroupEnum::Abdominales, 'Despegá los hombros del piso sin tirar del cuello.'],
        ['Elevación de piernas', MuscleGroupEnum::Abdominales, 'Espalda baja apoyada; subí las piernas sin impulso.'],
        ['Cinta', MuscleGroupEnum::Cardio, 'Caminata o trote al ritmo indicado.'],
        ['Bicicleta fija', MuscleGroupEnum::Cardio, 'Asiento a la altura de la cadera; ritmo constante.'],
        ['Remo ergómetro', MuscleGroupEnum::Cardio, 'Empujá con las piernas primero y después tirá con los brazos.'],
        ['Soga', MuscleGroupEnum::Cardio, 'Saltos cortos en puntas de pie, con las muñecas haciendo el giro.'],
        ['Burpees', MuscleGroupEnum::CuerpoCompleto, 'Bajá a plancha, volvé con un salto y terminá saltando con los brazos arriba.'],
        ['Peso muerto', MuscleGroupEnum::CuerpoCompleto, 'Barra pegada a las piernas y espalda recta; levantá empujando con las piernas.'],
        ['Kettlebell swing', MuscleGroupEnum::CuerpoCompleto, 'El impulso sale de la cadera, no de los brazos.'],
        ['Movilidad de cadera', MuscleGroupEnum::Movilidad, 'Círculos amplios y lentos, para los dos lados.'],
        ['Elongación de isquiotibiales', MuscleGroupEnum::Movilidad, 'Sostené la posición sin rebotar.'],
    ];

    /**
     * Carga el catálogo base de ejercicios.
     *
     * Precondiciones:
     * - Las migraciones están corridas (existe la tabla exercises).
     *
     * Postcondiciones:
     * - Existen los ejercicios de EXERCISES.
     * - Si uno con ese nombre ya existía (aunque esté dado de baja), no se toca: se respetan los
     *   cambios hechos desde el panel. Correrlo varias veces no duplica nada.
     */
    public function run(): void
    {
        // Recorre el catálogo base.
        foreach (self::EXERCISES as [$nombre, $grupo, $indicaciones]) {
            // Busca por nombre, incluidos los dados de baja; si no existe, lo crea.
            Exercise::withTrashed()->firstOrCreate(
                // Criterio de búsqueda.
                ['nombre' => $nombre],
                // Datos solo para el alta.
                ['grupo_muscular' => $grupo, 'indicaciones' => $indicaciones],
            );
        }
    }
}
