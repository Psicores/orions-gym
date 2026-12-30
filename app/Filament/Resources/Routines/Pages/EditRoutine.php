<?php

namespace App\Filament\Resources\Routines\Pages;

use App\Filament\Resources\Routines\RoutineResource;
use App\Models\Routine;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Editor de una plantilla o de la rutina de un socio.
 *
 * @property Routine $record
 */
class EditRoutine extends EditRecord
{
    protected static string $resource = RoutineResource::class;

    /**
     * Título: dice si es una plantilla o de qué socio es.
     *
     * Postcondiciones:
     * - "Plantilla: <nombre>" o "Rutina de <nombre> <apellido>".
     */
    public function getTitle(): string|Htmlable
    {
        // Plantilla o rutina de un socio.
        return $this->record->es_plantilla
            ? 'Plantilla: '.$this->record->nombre
            : 'Rutina de '.trim("{$this->record->client?->nombre} {$this->record->client?->apellido}");
    }

    protected function getHeaderActions(): array
    {
        return [
            // Asignar a un socio (solo en plantillas vigentes).
            RoutineResource::assignAction()->record($this->record),
            // Dar de baja (solo administradores).
            DeleteAction::make()->label('Dar de baja'),
            // Restaurar una dada de baja.
            RestoreAction::make(),
        ];
    }
}
