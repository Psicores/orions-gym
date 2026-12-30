<?php

namespace App\Filament\Resources\Routines\Pages;

use App\Filament\Resources\Routines\RoutineResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

/**
 * Alta de una plantilla. Las rutinas de socios no se crean acá: salen de asignar una plantilla.
 */
class CreateRoutine extends CreateRecord
{
    protected static string $resource = RoutineResource::class;

    protected static ?string $title = 'Nueva plantilla';

    /**
     * Completa los datos que no están en el formulario.
     *
     * Precondiciones:
     * - Hay una cuenta del personal con sesión.
     *
     * Postcondiciones:
     * - La rutina queda como plantilla, sin socio, armada por quien la crea.
     *
     * @param  array<string, mixed>  $data  Datos del formulario.
     * @return array<string, mixed> Datos a guardar.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Plantilla, sin socio, de quien la arma.
        return [...$data, 'es_plantilla' => true, 'client_id' => null, 'creada_por_user_id' => Auth::id()];
    }

    /**
     * Después de crearla, vuelve al listado.
     */
    protected function getRedirectUrl(): string
    {
        // Al listado de plantillas.
        return $this->getResource()::getUrl('index');
    }
}
