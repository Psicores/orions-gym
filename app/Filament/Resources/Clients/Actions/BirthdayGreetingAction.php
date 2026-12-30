<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Models\Client;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Acción "Saludar": abre WhatsApp con el saludo de cumpleaños ya escrito (ver
 * Client::birthdayGreetingUrl()).
 *
 * Es un enlace wa.me: el mensaje lo envía la persona, desde su propio WhatsApp. Usa el permiso de
 * novedades y no el de avisos, que es para temas de la cuenta.
 */
class BirthdayGreetingAction extends Action
{
    /**
     * Nombre interno de la acción (Filament lo usa para identificarla en la página).
     *
     * Postcondiciones:
     * - Devuelve "birthdayGreeting", así BirthdayGreetingAction::make() no necesita nombre.
     *
     * @return string|null Nombre por defecto de la acción.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'birthdayGreeting';
    }

    /**
     * Configura el botón y su enlace.
     *
     * Precondiciones:
     * - La acción se monta sobre un registro Client.
     *
     * Postcondiciones:
     * - El botón abre, en otra pestaña, el enlace de Client::birthdayGreetingUrl().
     * - No aparece si el socio no aceptó novedades o no tiene un celular válido.
     * - No guarda nada.
     */
    protected function setUp(): void
    {
        // Configuración base de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Saludar')
            // Ícono de torta.
            ->icon(Heroicon::OutlinedCake)
            // Gris: es un detalle, no compite con el cobro.
            ->color('gray')
            // Enlace wa.me con el saludo (null si no se le puede escribir).
            ->url(fn (Client $record): ?string => $record->birthdayGreetingUrl())
            // En otra pestaña, para no salir del panel.
            ->openUrlInNewTab()
            // Solo si aceptó novedades y hay a qué número escribirle.
            ->visible(fn (Client $record): bool => $record->canReceiveNewsByWhatsApp())
            // Qué hace.
            ->tooltip('Abre WhatsApp con el saludo ya escrito.');
    }
}
