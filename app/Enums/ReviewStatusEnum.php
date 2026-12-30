<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * En qué está la opinión que un socio dejó desde su portal (ver App\Models\MemberReview).
 */
enum ReviewStatusEnum: string implements HasColor, HasLabel
{
    // Nueva o cambiada por el socio: la tiene que mirar un administrador.
    case Pendiente = 'pendiente';
    // Se ve en la página pública.
    case Publicada = 'publicada';
    // Un administrador decidió no mostrarla (o la sacó del sitio).
    case NoPublicada = 'no_publicada';

    /**
     * Nombre del estado para mostrar en el panel y en la exportación.
     *
     * @return string Nombre legible.
     */
    public function getLabel(): string
    {
        // Elige el texto según el caso actual.
        return match ($this) {
            self::Pendiente => 'Para revisar',
            self::Publicada => 'Publicada',
            self::NoPublicada => 'No publicada',
        };
    }

    /**
     * Color del estado; ámbar para lo que espera una decisión, nunca rojo.
     *
     * @return string Color de Filament.
     */
    public function getColor(): string
    {
        // Elige el color según el caso actual.
        return match ($this) {
            self::Pendiente => 'warning',
            self::Publicada => 'success',
            self::NoPublicada => 'gray',
        };
    }
}
