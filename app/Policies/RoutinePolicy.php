<?php

namespace App\Policies;

use App\Models\Routine;
use App\Models\User;

/**
 * Permisos sobre las rutinas y plantillas.
 *
 * Todo el personal arma plantillas, las copia y ajusta las rutinas de los socios; solo un
 * administrador da de baja o restaura. Nadie borra definitivamente: el historial de los socios
 * las conserva. Filament la usa para el listado y para cada botón.
 */
class RoutinePolicy
{
    /**
     * Ver el listado de rutinas.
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
     * Ver una rutina.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function view(User $user, Routine $routine): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Armar una plantilla o una rutina.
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
     * Editar una rutina o plantilla.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function update(User $user, Routine $routine): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Dar de baja una rutina o plantilla (baja lógica).
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function delete(User $user, Routine $routine): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Dar de baja varias a la vez.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function deleteAny(User $user): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Restaurar una dada de baja.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function restore(User $user, Routine $routine): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Restaurar varias a la vez.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function restoreAny(User $user): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Borrar definitivamente.
     *
     * Postcondiciones:
     * - Siempre false: se perdería el historial. No modifica nada.
     */
    public function forceDelete(User $user, Routine $routine): bool
    {
        // Nunca.
        return false;
    }

    /**
     * Borrar definitivamente varias.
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
