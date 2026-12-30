<?php

namespace App\Filament\Resources\HolidayOpenings\Pages;

use App\Filament\Resources\HolidayOpenings\HolidayOpeningResource;
use App\Models\Client;
use App\Models\HolidayOpening;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Listado de aperturas en feriado, con el alta y la lista fija en ventanas.
 */
class ManageHolidayOpenings extends ManageRecords
{
    protected static string $resource = HolidayOpeningResource::class;

    protected static ?string $title = 'Aperturas en feriado';

    /**
     * Botones del encabezado.
     *
     * Postcondiciones:
     * - "Lista fija" cambia quiénes vienen marcados en las aperturas nuevas.
     * - "Nueva apertura" crea una y lleva a sus invitados, para avisarles.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            // Lista fija de invitados.
            $this->fixedListAction(),
            // Alta en una ventana.
            CreateAction::make()
                ->label('Nueva apertura')
                ->icon(Heroicon::OutlinedPlus)
                ->createAnother(false)
                ->modalHeading('Nueva apertura')
                ->modalIcon(Heroicon::OutlinedKey)
                ->modalWidth(Width::TwoExtraLarge)
                ->modalFooterActionsAlignment(Alignment::End)
                ->extraModalWindowAttributes(['class' => 'orions-modal'])
                // Lo que sigue es avisarles.
                ->successRedirectUrl(fn (HolidayOpening $record): string => HolidayOpeningResource::getUrl('guests', ['record' => $record])),
        ];
    }

    /**
     * Acción "Lista fija".
     *
     * Postcondiciones:
     * - Al guardar, la lista fija son exactamente los socios elegidos (ver
     *   HolidayOpening::replaceFixedList()). Las aperturas ya cargadas no cambian.
     *
     * @return Action La acción.
     */
    private function fixedListAction(): Action
    {
        return Action::make('fixedList')
            ->label('Lista fija')
            ->icon(Heroicon::OutlinedUserGroup)
            ->color('gray')
            ->modalHeading('Lista fija de invitados')
            ->modalDescription('Vienen marcados en cada apertura nueva. Las que ya cargaste no cambian.')
            ->modalIcon(Heroicon::OutlinedUserGroup)
            ->modalWidth(Width::TwoExtraLarge)
            ->modalFooterActionsAlignment(Alignment::End)
            ->extraModalWindowAttributes(['class' => 'orions-modal'])
            // Abre con los que están hoy.
            ->fillForm(fn (): array => ['clients' => HolidayOpening::fixedListIds()])
            ->schema([
                Select::make('clients')
                    ->label('Socios')
                    ->multiple()
                    // Busca por apellido, nombre o DNI.
                    ->getSearchResultsUsing(fn (string $search): array => Client::query()
                        ->where(fn (Builder $query): Builder => $query
                            ->whereLike('apellido', "%{$search}%")
                            ->orWhereLike('nombre', "%{$search}%")
                            ->orWhereLike('dni', "%{$search}%"))
                        ->orderBy('apellido')
                        ->orderBy('nombre')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (Client $client): array => [$client->id => HolidayOpeningResource::clientLabel($client)])
                        ->all())
                    // Nombre de los ya elegidos.
                    ->getOptionLabelsUsing(fn (array $values): array => Client::query()
                        ->whereKey($values)
                        ->get()
                        ->mapWithKeys(fn (Client $client): array => [$client->id => HolidayOpeningResource::clientLabel($client)])
                        ->all())
                    ->helperText('Los socios nuevos no entran solos: se agregan acá.'),
            ])
            ->modalSubmitActionLabel('Guardar')
            // Reemplaza la lista.
            ->action(fn (array $data) => HolidayOpening::replaceFixedList($data['clients'] ?? []))
            ->successNotificationTitle('Lista fija guardada')
            ->after(fn (Action $action) => $action->success());
    }
}
