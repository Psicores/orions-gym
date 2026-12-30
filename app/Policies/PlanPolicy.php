<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

/**
 * Permisos sobre los planes.
 *
 * Todo el personal ve el listado (un profe necesita los precios para cobrar e informar); solo un
 * administrador crea, edita, da de baja o restaura. Nadie borra definitivamente: las membresías
 * viejas conservan el plan. Filament la usa para el listado y para cada botón.
 */
class PlanPolicy
{
    /**
     * Ver el listado de planes.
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
     * Ver un plan.
     *
     * Postcondiciones:
     * - Siempre true. No modifica nada.
     */
    public function view(User $user, Plan $plan): bool
    {
        // Administradores y profes.
        return true;
    }

    /**
     * Crear un plan.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function create(User $user): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Editar un plan (nombre, precios y créditos).
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function update(User $user, Plan $plan): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Aumentar los precios de varios planes a la vez.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function increasePrices(User $user): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Dar de baja un plan (baja lógica).
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function delete(User $user, Plan $plan): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Dar de baja varios planes a la vez.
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
     * Restaurar un plan dado de baja.
     *
     * Postcondiciones:
     * - true solo para administradores. No modifica nada.
     */
    public function restore(User $user, Plan $plan): bool
    {
        // Solo administradores.
        return $user->isSiteAdmin();
    }

    /**
     * Restaurar varios planes a la vez.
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
     * Borrar definitivamente un plan.
     *
     * Postcondiciones:
     * - Siempre false: se perdería en las membresías viejas. No modifica nada.
     */
    public function forceDelete(User $user, Plan $plan): bool
    {
        // Nunca.
        return false;
    }

    /**
     * Borrar definitivamente varios planes.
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
