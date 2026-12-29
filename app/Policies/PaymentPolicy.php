<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Permisos sobre los pagos de cuotas.
 *
 * Todo el personal los ve. Se crean solo al cobrar (Client::registerPayment()), no se editan ni se
 * borran; corregirlos y anularlos es solo para administradores.
 */
class PaymentPolicy
{
    /**
     * Ver los pagos de un cliente: administradores y profes.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Ver un pago: administradores y profes.
     */
    public function view(User $user, Payment $payment): bool
    {
        return true;
    }

    /**
     * Crear desde el historial: nunca (se cobra con "Registrar pago").
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Editar: nunca (se corrige, que deja a la vista el original).
     */
    public function update(User $user, Payment $payment): bool
    {
        return false;
    }

    /**
     * Borrar: nunca (se anula).
     */
    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    /**
     * Borrar varios: nunca.
     */
    public function deleteAny(User $user): bool
    {
        return false;
    }

    /**
     * Anular o corregir un pago.
     *
     * Postcondiciones:
     * - true solo para administradores y si el pago no está anulado. No modifica nada.
     */
    public function void(User $user, Payment $payment): bool
    {
        // Administrador y pago vigente.
        return $user->isSiteAdmin() && ! $payment->isVoided();
    }
}
