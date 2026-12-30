<?php

namespace App\Policies;

use App\Models\Exercise;
use App\Models\User;

/**
 * Permisos sobre el catálogo de ejercicios.
 *
 * Los profes arman rutinas, así que todo el personal da de alta, edita, da de baja y restaura
 * ejercicios. Nadie los borra definitivamente: las rutinas viejas los conservan. Filament la usa
 * para el listado y para cada botón.
 */
class ExercisePolicy
{
    /**
     * Ver el listado de ejercicios.
     *
     * Precondiciones:
     * - $user es una cuenta del personal con sesión.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function viewAny(User $user): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Ver un ejercicio.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function view(User $user, Exercise $exercise): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Dar de alta un ejercicio.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function create(User $user): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Editar un ejercicio.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function update(User $user, Exercise $exercise): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Dar de baja un ejercicio (baja lógica).
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function delete(User $user, Exercise $exercise): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Dar de baja varios ejercicios a la vez.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function deleteAny(User $user): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Restaurar un ejercicio dado de baja.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function restore(User $user, Exercise $exercise): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Restaurar varios ejercicios a la vez.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function restoreAny(User $user): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Borrar definitivamente un ejercicio.
     *
     * Postcondiciones:
     * - Siempre false: se perdería en las rutinas viejas. No modifica nada.
     */
    public function forceDelete(User $user, Exercise $exercise): bool
    {
        // Nunca.
        return false;
    }

    /**
     * Borrar definitivamente varios ejercicios.
     *
     * Postcondiciones:
     * - Siempre false. No modifica nada.
     */
    public function forceDeleteAny(User $user): bool
    {
        // Nunca.
        return false;
    }
}
