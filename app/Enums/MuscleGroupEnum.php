<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Grupo muscular de un ejercicio del catálogo de Rutinas.
 *
 * El valor de texto es lo que se guarda en exercises.grupo_muscular. El orden de los casos es el
 * de las listas del panel.
 */
enum MuscleGroupEnum: string implements HasLabel
{
    // Cuádriceps, isquiotibiales y pantorrillas.
    case Piernas = 'piernas';
    // Glúteos y cadera.
    case Gluteos = 'gluteos';
    // Pectorales.
    case Pecho = 'pecho';
    // Dorsales, trapecio y lumbares.
    case Espalda = 'espalda';
    // Deltoides.
    case Hombros = 'hombros';
    // Bíceps y antebrazos.
    case Biceps = 'biceps';
    // Tríceps.
    case Triceps = 'triceps';
    // Abdominales y zona media.
    case Abdominales = 'abdominales';
    // Cinta, bici, remo, soga.
    case Cardio = 'cardio';
    // Ejercicios que trabajan todo el cuerpo (burpees, peso muerto...).
    case CuerpoCompleto = 'cuerpo_completo';
    // Elongación, movilidad y entrada en calor.
    case Movilidad = 'movilidad';

    /**
     * Nombre del grupo para mostrar en el panel y en el portal.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve un texto no vacío, distinto para cada grupo. No modifica nada.
     *
     * @return string Nombre legible.
     */
    public function getLabel(): string
    {
        // Un texto por caso.
        return match ($this) {
            self::Piernas => 'Piernas',
            self::Gluteos => 'Glúteos',
            self::Pecho => 'Pecho',
            self::Espalda => 'Espalda',
            self::Hombros => 'Hombros',
            self::Biceps => 'Bíceps',
            self::Triceps => 'Tríceps',
            self::Abdominales => 'Abdominales',
            self::Cardio => 'Cardio',
            self::CuerpoCompleto => 'Cuerpo completo',
            self::Movilidad => 'Movilidad',
        };
    }
}
