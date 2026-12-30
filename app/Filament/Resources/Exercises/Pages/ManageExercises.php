<?php

namespace App\Filament\Resources\Exercises\Pages;

use App\Filament\Resources\Exercises\ExerciseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ManageExercises extends ManageRecords
{
    protected static string $resource = ExerciseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Todo el personal da de alta ejercicios (ver ExercisePolicy).
            CreateAction::make()
                // Ícono del botón "Crear ejercicio".
                ->icon(Heroicon::OutlinedPlus)
                // Sin "Crear y crear otro": el modal solo guarda o cancela.
                ->createAnother(false)
                // Ícono del modal.
                ->modalIcon(Heroicon::OutlinedBolt)
                // Ayuda debajo del título.
                ->modalDescription('Nombre y grupo muscular son obligatorios; lo demás se puede completar después.')
                // Modal ancho: dos columnas.
                ->modalWidth(Width::TwoExtraLarge)
                // Botones a la derecha.
                ->modalFooterActionsAlignment(Alignment::End)
                // Cabecera en el color principal.
                ->extraModalWindowAttributes(['class' => 'orions-modal']),
        ];
    }
}
