<?php

namespace App\Filament\Resources\Routines;

use App\Enums\MuscleGroupEnum;
use App\Filament\Resources\Exercises\ExerciseResource;
use App\Filament\Resources\Routines\Pages\CreateRoutine;
use App\Filament\Resources\Routines\Pages\EditRoutine;
use App\Filament\Resources\Routines\Pages\ListRoutines;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Rutinas y plantillas.
 *
 * El listado tiene dos pestañas: Plantillas (rutinas modelo que se copian) y De socios (la activa
 * de cada uno y su historial). El editor arma la rutina por días (Día A, B…), cada uno con sus
 * ejercicios; días y ejercicios se reordenan arrastrando. Todo el personal arma y asigna; solo un
 * administrador da de baja (ver App\Policies\RoutinePolicy).
 */
class RoutineResource extends Resource
{
    protected static ?string $model = Routine::class;

    // URL en castellano: /admin/rutinas.
    protected static ?string $slug = 'rutinas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    // Grupo "Rutinas" del menú, el mismo de los ejercicios.
    protected static string|UnitEnum|null $navigationGroup = ExerciseResource::NAVIGATION_GROUP;

    // Primero del grupo; Ejercicios va después.
    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Rutinas y plantillas';

    protected static ?string $modelLabel = 'rutina';

    protected static ?string $pluralModelLabel = 'rutinas';

    protected static ?string $recordTitleAttribute = 'nombre';

    /**
     * Páginas con las que se marca "Rutinas y plantillas" en el menú: solo las suyas, no la de los
     * ejercicios, que comparte el comienzo de la dirección.
     *
     * @return list<string>
     */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return array_map(fn (string $page): string => self::getRouteBaseName().'.'.$page, array_keys(self::getPages()));
    }

    /**
     * Editor de una rutina o plantilla.
     *
     * Precondiciones:
     * - Existen las tablas de rutinas y de ejercicios.
     *
     * Postcondiciones:
     * - Datos: nombre (obligatorio), objetivo y notas; en la rutina de un socio, el socio (solo
     *   lectura).
     * - Días: al menos uno, cada uno con nombre y sus ejercicios; días y ejercicios se agregan,
     *   duplican, borran y reordenan, y el orden se guarda.
     * - Cada ejercicio: el del catálogo (obligatorio; agrupados por grupo muscular, sin los dados
     *   de baja salvo el que ya estaba elegido), series, repeticiones o tiempo, descanso, carga y nota.
     *
     * @param  Schema  $schema  Esquema vacío que entrega Filament.
     * @return Schema El esquema del editor.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            // Una columna: los días ocupan todo el ancho.
            ->columns(1)
            ->components([
                // Datos generales.
                Section::make('Datos')
                    ->columns(2)
                    ->schema([
                        // Socio dueño (solo en las rutinas de socios; no se cambia).
                        TextEntry::make('socio')
                            ->label('Socio')
                            ->state(fn (?Routine $record): ?string => $record?->client ? "{$record->client->apellido}, {$record->client->nombre}" : null)
                            ->visible(fn (?Routine $record): bool => $record?->client_id !== null)
                            ->columnSpanFull(),
                        // Nombre de la rutina.
                        TextInput::make('nombre')
                            ->label('Nombre')
                            ->placeholder('Ej.: Principiante 3 días')
                            ->required()
                            ->maxLength(120),
                        // Para qué es.
                        TextInput::make('objetivo')
                            ->label('Objetivo')
                            ->placeholder('Ej.: Fuerza, bajar de peso')
                            ->maxLength(255),
                        // Indicaciones generales.
                        Textarea::make('notas')
                            ->label('Notas')
                            ->helperText('Opcional. Entrada en calor, frecuencia o lo que el socio tenga que saber.')
                            ->rows(2)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                // Días de la rutina, con sus ejercicios.
                Repeater::make('days')
                    ->label('Días')
                    // Guarda en routine_days.
                    ->relationship()
                    // Guarda el orden al arrastrar.
                    ->orderColumn('orden')
                    // Arranca con un día.
                    ->defaultItems(1)
                    // Una rutina sin días no sirve.
                    ->minItems(1)
                    ->addActionLabel('Agregar día')
                    // Duplicar un día parecido ahorra cargarlo de nuevo.
                    ->cloneable()
                    // Se pliegan para ver la rutina entera.
                    ->collapsible()
                    // Título de cada día: su nombre.
                    ->itemLabel(fn (array $state): string => filled($state['nombre'] ?? null) ? $state['nombre'] : 'Día nuevo')
                    ->schema([
                        // Nombre libre del día.
                        TextInput::make('nombre')
                            ->label('Nombre del día')
                            ->placeholder('Ej.: Día A · Piernas')
                            ->required()
                            ->maxLength(60)
                            // Actualiza el título del día al salir del campo.
                            ->live(onBlur: true),
                        // Ejercicios del día.
                        Repeater::make('lines')
                            ->label('Ejercicios')
                            // Guarda en routine_lines.
                            ->relationship()
                            // Guarda el orden al arrastrar.
                            ->orderColumn('orden')
                            // Arranca con un ejercicio para cargar.
                            ->defaultItems(1)
                            ->addActionLabel('Agregar ejercicio')
                            // En el celular, dos columnas; en la PC, todo en un renglón.
                            ->columns(['default' => 2, 'lg' => 6])
                            ->schema(self::lineFields()),
                    ]),
            ]);
    }

    /**
     * Campos de un renglón (un ejercicio del día).
     *
     * Precondiciones:
     * - Existe la tabla exercises.
     *
     * Postcondiciones:
     * - Devuelve el ejercicio (obligatorio) y los textos opcionales: series, repeticiones o
     *   tiempo, descanso, carga y nota.
     *
     * @return array<int, mixed> Campos del renglón.
     */
    private static function lineFields(): array
    {
        return [
            // Ejercicio del catálogo, buscable.
            Select::make('exercise_id')
                ->label('Ejercicio')
                // Agrupados por grupo muscular; un dado de baja solo si ya estaba elegido.
                ->options(fn (?string $state): array => self::exerciseOptions($state !== null ? (int) $state : null))
                ->searchable()
                ->required()
                // Ancho completo en el celular; dos lugares en la PC.
                ->columnSpan(['default' => 2, 'lg' => 2]),
            // Series.
            TextInput::make('series')
                ->label('Series')
                ->integer()
                ->minValue(1)
                ->maxValue(99),
            // Repeticiones o tiempo, como texto.
            TextInput::make('repeticiones')
                ->label('Reps o tiempo')
                ->placeholder('10-12 · 30 s')
                ->maxLength(30),
            // Descanso entre series.
            TextInput::make('descanso')
                ->label('Descanso')
                ->placeholder('60 s')
                ->maxLength(30),
            // Carga sugerida.
            TextInput::make('carga')
                ->label('Carga')
                ->placeholder('20 kg')
                ->maxLength(30),
            // Aclaración para el socio.
            TextInput::make('nota')
                ->label('Nota')
                ->placeholder('Ej.: bajar lento, 3 segundos')
                ->maxLength(255)
                ->columnSpanFull(),
        ];
    }

    /**
     * Opciones de ejercicios para el selector, agrupadas por grupo muscular.
     *
     * Precondiciones:
     * - Existe la tabla exercises.
     *
     * Postcondiciones:
     * - Devuelve [grupo => [id => nombre]] con los ejercicios vigentes, en el orden de los grupos
     *   (MuscleGroupEnum) y alfabético dentro de cada uno.
     * - Si $current es un ejercicio dado de baja, también lo incluye, marcado "(dado de baja)":
     *   una rutina vieja se sigue pudiendo guardar sin cambiarlo. No modifica nada.
     *
     * @param  int|null  $current  Ejercicio ya elegido en el renglón.
     * @return array<string, array<int, string>> Opciones agrupadas.
     */
    public static function exerciseOptions(?int $current = null): array
    {
        // Vigentes, más el elegido aunque esté dado de baja.
        $exercises = Exercise::withTrashed()
            ->where(fn (Builder $query) => $query->whereNull('deleted_at')->when($current !== null, fn (Builder $query) => $query->orWhere('id', $current)))
            ->orderBy('nombre')
            ->get();

        // Un grupo por cada grupo muscular, en el orden del enum.
        $options = [];
        foreach (MuscleGroupEnum::cases() as $group) {
            // Ejercicios de este grupo.
            $items = $exercises
                ->filter(fn (Exercise $exercise): bool => $exercise->grupo_muscular === $group)
                ->mapWithKeys(fn (Exercise $exercise): array => [$exercise->id => $exercise->nombre.($exercise->trashed() ? ' (dado de baja)' : '')])
                ->all();

            // Los grupos vacíos no se muestran.
            if ($items !== []) {
                $options[$group->getLabel()] = $items;
            }
        }

        // Opciones listas para el selector.
        return $options;
    }

    /**
     * Listado de rutinas y plantillas (las pestañas están en ListRoutines).
     *
     * Precondiciones:
     * - Existen las tablas de rutinas y de clientes.
     *
     * Postcondiciones:
     * - Muestra nombre, socio (en las de socios), situación (activa o hasta qué fecha), objetivo,
     *   cantidad de días, quién la armó y la última modificación.
     * - Se busca por nombre o por socio; se filtran las dadas de baja.
     * - En las plantillas: asignar a un socio y duplicar. Dar de baja y restaurar, solo
     *   administradores.
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public static function table(Table $table): Table
    {
        return $table
            // Título de cada fila en mensajes y confirmaciones.
            ->recordTitleAttribute('nombre')
            // En el celular cada rutina es una tarjeta.
            ->stackedOnMobile()
            // Trae socio y autor en la misma consulta, y cuenta los días.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'author'])->withCount('days'))
            ->columns([
                // Nombre, buscable.
                TextColumn::make('nombre')
                    ->label('Nombre')
                    // En el celular es el título de la tarjeta.
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    ->searchable()
                    ->sortable(),
                // Socio (solo en las de socios).
                TextColumn::make('client.apellido')
                    ->label('Socio')
                    ->formatStateUsing(fn (Routine $record): string => "{$record->client?->apellido}, {$record->client?->nombre}")
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('client', fn (Builder $query): Builder => $query
                        ->where('apellido', 'like', "%{$search}%")
                        ->orWhere('nombre', 'like', "%{$search}%")
                        ->orWhere('dni', 'like', "{$search}%")))
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? null) === 'socios'),
                // Activa o hasta cuándo se usó.
                TextColumn::make('fecha_fin')
                    ->label('Situación')
                    ->badge()
                    ->state(fn (Routine $record): string => $record->fecha_fin === null ? 'Activa' : 'Hasta '.$record->fecha_fin->format('d/m/Y'))
                    ->color(fn (Routine $record): string => $record->fecha_fin === null ? 'success' : 'gray')
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? null) === 'socios'),
                // Para qué es.
                TextColumn::make('objetivo')
                    ->label('Objetivo')
                    ->placeholder('—')
                    ->visibleFrom('md'),
                // Cantidad de días.
                TextColumn::make('days_count')
                    ->label('Días')
                    ->sortable(),
                // Quién la armó.
                TextColumn::make('author.name')
                    ->label('Armada por')
                    ->placeholder('—')
                    ->visibleFrom('lg'),
                // Última modificación.
                TextColumn::make('updated_at')
                    ->label('Modificada')
                    ->since()
                    ->sortable()
                    ->visibleFrom('md'),
            ])
            // Las más recientes primero.
            ->defaultSort('updated_at', 'desc')
            ->filters([
                // Vigentes, dadas de baja o todas.
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Abre el editor.
                EditAction::make(),
                // Copia una plantilla como la rutina de un socio.
                self::assignAction(),
                // El resto, en el menú de tres puntos.
                ActionGroup::make([
                    // Otra plantilla igual, para armar una parecida.
                    self::duplicateAction(),
                    // Dar de baja (solo administradores, ver RoutinePolicy).
                    DeleteAction::make()
                        ->label('Dar de baja'),
                    // Restaurar una dada de baja.
                    RestoreAction::make(),
                ]),
            ]);
    }

    /**
     * Botón "Asignar a un socio" de una plantilla.
     *
     * Precondiciones:
     * - Se usa en la tabla de rutinas.
     *
     * Postcondiciones:
     * - Solo aparece en plantillas vigentes. Pide el socio (buscando por apellido, nombre o DNI),
     *   le asigna una copia con Routine::assignTo() (su rutina anterior pasa al historial) y abre
     *   la copia en el editor para ajustarla.
     *
     * @return Action El botón.
     */
    public static function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Asignar')
            ->tooltip('Copiar esta plantilla como la rutina de un socio')
            ->icon(Heroicon::OutlinedUserPlus)
            // Solo plantillas vigentes.
            ->visible(fn (Routine $record): bool => $record->es_plantilla && ! $record->trashed())
            ->modalHeading('Asignar a un socio')
            ->modalDescription('El socio recibe una copia que podés ajustar sin tocar la plantilla. Si ya tenía una rutina, pasa a su historial.')
            ->modalSubmitActionLabel('Asignar')
            ->schema([
                // Socio, buscando por apellido, nombre o DNI.
                Select::make('client_id')
                    ->label('Socio')
                    ->searchable()
                    ->required()
                    // Busca entre los socios vigentes.
                    ->getSearchResultsUsing(fn (string $search): array => Client::query()
                        ->where(fn (Builder $query): Builder => $query
                            ->where('apellido', 'like', "%{$search}%")
                            ->orWhere('nombre', 'like', "%{$search}%")
                            ->orWhere('dni', 'like', "{$search}%"))
                        ->orderBy('apellido')
                        ->limit(20)
                        ->get()
                        ->mapWithKeys(fn (Client $client): array => [$client->id => "{$client->apellido}, {$client->nombre} · DNI {$client->dni}"])
                        ->all())
                    // Texto del elegido.
                    ->getOptionLabelUsing(fn ($value): ?string => ($client = Client::find($value)) ? "{$client->apellido}, {$client->nombre}" : null),
            ])
            ->action(function (Routine $record, array $data, Action $action): void {
                // Copia para el socio elegido, armada por quien la asigna.
                /** @var User $user */
                $user = Auth::user();
                $copy = $record->assignTo(Client::query()->findOrFail($data['client_id']), $user);

                // Avisa y abre la copia para ajustarla.
                Notification::make()->title('Rutina asignada')->body('Ajustala para el socio si hace falta.')->success()->send();
                $action->redirect(EditRoutine::getUrl(['record' => $copy]));
            });
    }

    /**
     * Botón "Duplicar" de una plantilla.
     *
     * Precondiciones:
     * - Se usa en la tabla de rutinas.
     *
     * Postcondiciones:
     * - Solo aparece en plantillas vigentes. Crea otra plantilla igual con Routine::duplicate()
     *   y la abre en el editor.
     *
     * @return Action El botón.
     */
    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')
            ->label('Duplicar')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            // Solo plantillas vigentes.
            ->visible(fn (Routine $record): bool => $record->es_plantilla && ! $record->trashed())
            ->requiresConfirmation()
            ->modalHeading('Duplicar plantilla')
            ->modalDescription('Se crea otra plantilla igual, para armar una parecida.')
            ->action(function (Routine $record, Action $action): void {
                // La copia, armada por quien duplica.
                /** @var User $user */
                $user = Auth::user();
                $copy = $record->duplicate($user);

                // La abre en el editor.
                Notification::make()->title('Plantilla duplicada')->success()->send();
                $action->redirect(EditRoutine::getUrl(['record' => $copy]));
            });
    }

    /**
     * Consulta para abrir una rutina desde la URL, incluidas las dadas de baja.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Una rutina dada de baja se puede abrir en el editor (para restaurarla).
     *
     * @return Builder<Routine>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        // Sin el filtro que oculta las dadas de baja.
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            // Listado con pestañas Plantillas / De socios.
            'index' => ListRoutines::route('/'),
            // Nueva plantilla.
            'create' => CreateRoutine::route('/crear'),
            // Editor.
            'edit' => EditRoutine::route('/{record}/editar'),
        ];
    }
}
