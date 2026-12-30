<?php

namespace App\Filament\Resources\Clients\RelationManagers;

use App\Filament\Resources\Routines\Pages\EditRoutine;
use App\Models\Client;
use App\Models\Routine;
use App\Models\User;
use App\Services\Routines\LoadProgress;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pestaña "Rutina" de la ficha del cliente.
 *
 * Muestra la rutina activa y el historial. Desde acá se ve una rutina completa, se asigna otra
 * (de una plantilla o en blanco; la anterior pasa al historial), se abre el editor, se finaliza
 * la activa y se mira el progreso (días hechos y evolución de cargas), sin salir de la ficha.
 *
 * @property Client $ownerRecord
 */
class ClientRoutinesRelationManager extends RelationManager
{
    protected static string $relationship = 'routines';

    protected static ?string $title = 'Rutina';

    protected static ?string $modelLabel = 'rutina';

    protected static ?string $pluralModelLabel = 'rutinas';

    /**
     * La pestaña está siempre, aunque el socio no tenga rutinas: desde ahí se le asigna la primera.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        // Todo el personal ve la pestaña.
        return true;
    }

    /**
     * Tabla con la rutina activa y el historial del socio.
     *
     * Precondiciones:
     * - Se muestra dentro de la ficha de un cliente existente.
     *
     * Postcondiciones:
     * - Lista las rutinas del socio, la activa primero y después de la más nueva a la más vieja,
     *   con situación, fechas, días, plantilla de origen y quién la armó.
     * - Ofrece "Asignar rutina" arriba, y por rutina "Ver", "Editar" y (la activa) "Finalizar".
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public function table(Table $table): Table
    {
        return $table
            // Título de cada fila en mensajes.
            ->recordTitleAttribute('nombre')
            // Trae plantilla y autor, y cuenta los días.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['template', 'author'])->withCount('days')->reorder()->orderByRaw('fecha_fin is not null')->latest('fecha_inicio')->latest('id'))
            // En el celular cada rutina es una tarjeta.
            ->stackedOnMobile()
            ->emptyStateHeading('Sin rutina')
            ->emptyStateDescription('Asignale una desde una plantilla o armala en blanco.')
            ->columns([
                // Nombre y, debajo, la plantilla de origen (sin columna propia: así entran los tres botones).
                TextColumn::make('nombre')
                    ->label('Rutina')
                    ->description(fn (Routine $record): string => $record->template === null ? 'Armada en blanco' : 'Plantilla: '.$record->template->nombre)
                    ->weight('bold'),
                // Activa o hasta cuándo se usó.
                TextColumn::make('fecha_fin')
                    ->label('Situación')
                    ->badge()
                    ->state(fn (Routine $record): string => $record->fecha_fin === null ? 'Activa' : 'Hasta '.$record->fecha_fin->format('d/m/Y'))
                    ->color(fn (Routine $record): string => $record->fecha_fin === null ? 'success' : 'gray'),
                // Desde cuándo.
                TextColumn::make('fecha_inicio')
                    ->label('Desde')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                // Cantidad de días.
                TextColumn::make('days_count')
                    ->label('Días'),
                // Quién la armó.
                TextColumn::make('author.name')
                    ->label('Armada por')
                    ->placeholder('—')
                    ->visibleFrom('lg'),
            ])
            ->headerActions([
                // Evolución de las cargas que anotó el socio.
                Action::make('progress')
                    ->label('Progreso')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->color('gray')
                    ->modalHeading('Progreso')
                    ->modalDescription('Lo que el socio anotó en "Mi rutina": días hechos y carga de cada ejercicio.')
                    ->modalContent(fn () => view('filament.routines.load-progress', [
                        // Evolución por ejercicio.
                        'rows' => LoadProgress::forClient($this->ownerRecord),
                        // Días hechos en los últimos 30 días.
                        'recentDays' => $this->ownerRecord->routineSessions()->whereDate('fecha', '>=', today()->subDays(29))->count(),
                        // Último día hecho.
                        'lastSession' => $this->ownerRecord->routineSessions()->latest('fecha')->latest('id')->first(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
                // Nueva rutina para el socio.
                $this->assignAction(),
            ])
            ->recordActions([
                // La rutina completa, en una ventana.
                Action::make('view')
                    ->label('Ver')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading(fn (Routine $record): string => $record->nombre)
                    ->modalContent(fn (Routine $record) => view('filament.routines.routine-summary', ['routine' => $record->load('days.lines.exercise')]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
                // Abre el editor.
                Action::make('edit')
                    ->label('Editar')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Routine $record): string => EditRoutine::getUrl(['record' => $record])),
                // Pasa la activa al historial, sin darle otra.
                Action::make('finish')
                    ->label('Finalizar')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->color('gray')
                    ->visible(fn (Routine $record): bool => $record->isActive())
                    ->requiresConfirmation()
                    ->modalHeading('Finalizar la rutina')
                    ->modalDescription('Pasa al historial con la fecha de hoy y el socio queda sin rutina activa.')
                    ->action(function (Routine $record): void {
                        // Fin hoy.
                        $record->finish();
                        Notification::make()->title('Rutina finalizada')->success()->send();
                    }),
            ]);
    }

    /**
     * Botón "Asignar rutina": desde una plantilla o en blanco.
     *
     * Precondiciones:
     * - La pestaña está dentro de la ficha de un cliente.
     *
     * Postcondiciones:
     * - Con plantilla: le asigna una copia (Routine::assignTo()), avisa con un enlace para
     *   ajustarla y se queda en la ficha.
     * - En blanco: crea la rutina con el nombre indicado (Routine::startBlankFor()) y abre el
     *   editor para cargarla.
     * - En los dos casos la rutina activa anterior pasa al historial (la ventana lo avisa).
     *
     * @return Action El botón.
     */
    private function assignAction(): Action
    {
        return Action::make('assignRoutine')
            ->label('Asignar rutina')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Asignar rutina')
            // Avisa qué pasa con la actual.
            ->modalDescription(fn (): string => ($active = $this->ownerRecord->activeRoutine)
                ? "La rutina actual ({$active->nombre}) pasa al historial."
                : 'El socio todavía no tiene rutina.')
            ->modalSubmitActionLabel('Asignar')
            ->schema([
                // Plantilla de origen, o en blanco.
                Select::make('template_id')
                    ->label('Plantilla')
                    ->options(fn (): array => Routine::query()->templates()->orderBy('nombre')->pluck('nombre', 'id')->all())
                    ->placeholder('En blanco')
                    ->searchable()
                    ->helperText('Se copia para el socio; después la podés ajustar sin tocar la plantilla.')
                    // Muestra u oculta el nombre al momento.
                    ->live(),
                // Nombre de una rutina en blanco.
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->default(fn (): string => 'Rutina de '.$this->ownerRecord->nombre)
                    ->maxLength(120)
                    ->required(fn (Get $get): bool => blank($get('template_id')))
                    ->visible(fn (Get $get): bool => blank($get('template_id'))),
            ])
            ->action(function (array $data, Action $action): void {
                // Quién la asigna.
                /** @var User $user */
                $user = Auth::user();

                // En blanco: la crea y abre el editor para cargarla.
                if (blank($data['template_id'] ?? null)) {
                    $routine = Routine::startBlankFor($this->ownerRecord, $user, $data['nombre']);
                    $action->redirect(EditRoutine::getUrl(['record' => $routine]));

                    return;
                }

                // Desde una plantilla: copia y se queda en la ficha.
                $routine = Routine::query()->templates()->findOrFail($data['template_id'])->assignTo($this->ownerRecord, $user);
                Notification::make()
                    ->title('Rutina asignada')
                    ->body('Si hace falta, ajustala para el socio.')
                    ->success()
                    ->actions([
                        // Enlace al editor de la copia.
                        Action::make('adjust')->label('Ajustar')->url(EditRoutine::getUrl(['record' => $routine])),
                    ])
                    ->send();
            });
    }
}
