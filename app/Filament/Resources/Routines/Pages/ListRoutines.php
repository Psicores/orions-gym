<?php

namespace App\Filament\Resources\Routines\Pages;

use App\Filament\Resources\Routines\RoutineResource;
use App\Models\Routine;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Listado de rutinas, en dos pestañas: Plantillas y De socios.
 */
class ListRoutines extends ListRecords
{
    protected static string $resource = RoutineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Nueva plantilla (las rutinas de socios salen de asignar una).
            CreateAction::make()
                ->label('Nueva plantilla')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    /**
     * Pestañas del listado.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - "Plantillas" muestra solo plantillas (la primera, por defecto); "De socios", las rutinas
     *   de socios, activas e historial, con cuántas activas hay.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            // Rutinas modelo.
            'plantillas' => Tab::make('Plantillas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('es_plantilla', true)),
            // Rutinas de socios, con el número de activas.
            'socios' => Tab::make('De socios')
                ->badge(fn (): int => Routine::query()->active()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('es_plantilla', false)),
        ];
    }
}
