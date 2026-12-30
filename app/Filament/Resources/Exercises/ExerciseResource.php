<?php

namespace App\Filament\Resources\Exercises;

use App\Enums\MuscleGroupEnum;
use App\Filament\Resources\Exercises\Pages\ManageExercises;
use App\Models\Exercise;
use App\Support\ImageOptimizer;
use BackedEnum;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Catálogo de ejercicios.
 *
 * Todo el personal da de alta, edita, da de baja y restaura (ver App\Policies\ExercisePolicy).
 * Un ejercicio dado de baja no se ofrece en las rutinas nuevas, pero las viejas lo conservan.
 */
class ExerciseResource extends Resource
{
    /** Nombre del grupo del menú lateral con todo lo de Rutinas. */
    public const string NAVIGATION_GROUP = 'Rutinas';

    protected static ?string $model = Exercise::class;

    // URL en castellano: /admin/rutinas/ejercicios.
    protected static ?string $slug = 'rutinas/ejercicios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    // Grupo "Rutinas" del menú.
    protected static string|UnitEnum|null $navigationGroup = self::NAVIGATION_GROUP;

    // Después de las rutinas y plantillas.
    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Ejercicios';

    protected static ?string $modelLabel = 'ejercicio';

    protected static ?string $pluralModelLabel = 'ejercicios';

    protected static ?string $recordTitleAttribute = 'nombre';

    /**
     * Formulario de alta y edición de un ejercicio (en una ventana modal).
     *
     * Precondiciones:
     * - Existe la tabla exercises.
     *
     * Postcondiciones:
     * - Obligatorios: nombre (único, también entre los dados de baja) y grupo muscular.
     *   Opcionales: indicaciones, enlace de YouTube y foto.
     * - El enlace solo se acepta si es de un video de YouTube; se guarda en una forma única
     *   (ver Exercise::booted()).
     * - La foto se guarda achicada (800×800 como máximo) y liviana (ver ImageOptimizer).
     *
     * @param  Schema  $schema  Esquema vacío que entrega Filament.
     * @return Schema El esquema con los campos.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            // Dos columnas.
            ->columns(2)
            ->components([
                // Nombre que ve el socio en su rutina.
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->placeholder('Ej.: Sentadilla búlgara')
                    ->required()
                    ->maxLength(120)
                    // No se repite (ignora el propio al editar).
                    ->unique(Exercise::class, 'nombre', ignoreRecord: true)
                    // Mensaje claro si ya existe.
                    ->validationMessages(['unique' => 'Ya hay un ejercicio con ese nombre (puede estar dado de baja).']),
                // Grupo muscular, de la lista fija.
                Select::make('grupo_muscular')
                    ->label('Grupo muscular')
                    ->options(MuscleGroupEnum::class)
                    ->required(),
                // Cómo se hace.
                Textarea::make('indicaciones')
                    ->label('Indicaciones')
                    ->helperText('Opcional. Cómo se hace y qué cuidar; lo ve el socio en su rutina.')
                    ->rows(3)
                    ->maxLength(2000)
                    // Ancho completo.
                    ->columnSpanFull(),
                // Enlace del video.
                TextInput::make('video_url')
                    ->label('Video de YouTube')
                    ->placeholder('https://youtu.be/…')
                    ->helperText('Opcional. Pegá el enlace del video; no se suben videos al sistema.')
                    ->maxLength(255)
                    // Solo enlaces de videos de YouTube.
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        // Vacío está bien; si hay algo, tiene que ser de YouTube.
                        if (filled($value) && Exercise::youtubeId((string) $value) === null) {
                            $fail('Tiene que ser el enlace de un video de YouTube.');
                        }
                    })
                    // Ancho completo.
                    ->columnSpanFull(),
                // Foto del ejercicio.
                FileUpload::make('imagen_path')
                    ->label('Foto')
                    // Solo imágenes.
                    ->image()
                    // Disco público (se muestra en el portal del socio).
                    ->disk('public')
                    // Carpeta dentro del disco.
                    ->directory('exercises')
                    // Original de hasta 10 MB (foto del celular); se guarda mucho más liviana.
                    ->maxSize(10240)
                    // 800×800 como máximo y liviana en el servidor (ver ImageOptimizer).
                    ->when(true, fn (FileUpload $field) => ImageOptimizer::configure($field, 800, 800))
                    ->helperText('Opcional. Una foto de la posición ayuda a reconocer el ejercicio.')
                    // Ancho completo.
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Listado de ejercicios.
     *
     * Precondiciones:
     * - Existe la tabla exercises.
     *
     * Postcondiciones:
     * - Muestra foto, nombre, grupo muscular y si tiene video.
     * - Se busca por nombre; se filtra por grupo muscular y bajas.
     * - Editar, dar de baja y restaurar están para todo el personal (ver ExercisePolicy).
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public static function table(Table $table): Table
    {
        return $table
            // Título de cada fila en mensajes y confirmaciones.
            ->recordTitleAttribute('nombre')
            // En el celular cada ejercicio es una tarjeta (ver .orions-stack-* en filament/admin/styles.blade.php).
            ->stackedOnMobile()
            ->columns([
                // Foto chica.
                ImageColumn::make('imagen_path')
                    ->label('')
                    ->disk('public')
                    ->square()
                    ->imageSize(40)
                    // En el celular no entra: la tarjeta arranca por el nombre.
                    ->visibleFrom('sm'),
                // Nombre, buscable.
                TextColumn::make('nombre')
                    ->label('Nombre')
                    // En el celular es el título de la tarjeta.
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    ->searchable()
                    ->sortable(),
                // Grupo muscular.
                TextColumn::make('grupo_muscular')
                    ->label('Grupo muscular')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                // Si tiene video; el ícono abre el video en otra pestaña.
                IconColumn::make('video_url')
                    ->label('Video')
                    ->icon(fn (?string $state): ?Heroicon => filled($state) ? Heroicon::OutlinedPlayCircle : null)
                    ->color('primary')
                    ->url(fn (Exercise $record): ?string => $record->video_url, shouldOpenInNewTab: true)
                    ->tooltip('Ver el video'),
            ])
            // Alfabético.
            ->defaultSort('nombre')
            ->filters([
                // Por grupo muscular.
                SelectFilter::make('grupo_muscular')
                    ->label('Grupo muscular')
                    ->options(MuscleGroupEnum::class),
                // Vigentes, dados de baja o todos.
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Editar en una ventana modal.
                EditAction::make()
                    ->modalIcon(Heroicon::OutlinedPencilSquare)
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalFooterActionsAlignment(Alignment::End)
                    ->extraModalWindowAttributes(['class' => 'orions-modal']),
                // El resto, en el menú de tres puntos.
                ActionGroup::make([
                    // Dar de baja (baja lógica): las rutinas viejas lo conservan.
                    DeleteAction::make()
                        ->label('Dar de baja')
                        ->modalHeading('Dar de baja el ejercicio')
                        ->modalDescription('No se ofrece más en las rutinas nuevas; las que ya lo tienen lo siguen mostrando. Se puede restaurar.'),
                    // Restaurar uno dado de baja.
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Dar de baja los seleccionados.
                    DeleteBulkAction::make()
                        ->label('Dar de baja'),
                    // Restaurar los seleccionados.
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            // Única página: el listado, con alta y edición en ventanas modales.
            'index' => ManageExercises::route('/'),
        ];
    }
}
