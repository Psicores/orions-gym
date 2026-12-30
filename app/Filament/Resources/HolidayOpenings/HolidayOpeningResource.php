<?php

namespace App\Filament\Resources\HolidayOpenings;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\HolidayOpenings\Pages\HolidayOpeningGuests;
use App\Filament\Resources\HolidayOpenings\Pages\ManageHolidayOpenings;
use App\Models\Client;
use App\Models\HolidayOpening;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aperturas en feriado: los días en que el gimnasio abre solo para los invitados del dueño.
 *
 * Solo para administradores (ver AdminOnly).
 */
class HolidayOpeningResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = HolidayOpening::class;

    // URL en castellano: /admin/aperturas-en-feriado.
    protected static ?string $slug = 'aperturas-en-feriado';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    // En la parte de arriba del menú, con Clientes y QR de ingreso.
    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Aperturas en feriado';

    protected static ?string $breadcrumb = 'Aperturas en feriado';

    protected static ?string $modelLabel = 'apertura';

    protected static ?string $pluralModelLabel = 'aperturas en feriado';

    /**
     * Arma el formulario de una apertura.
     *
     * Precondiciones:
     * - Existen las tablas de la migración create_holiday_openings_tables.
     *
     * Postcondiciones:
     * - Fecha (de hoy en adelante, una sola apertura por día), desde y hasta son obligatorios, y
     *   "hasta" es posterior a "desde". La nota es opcional.
     * - Al crear, "Invitados" viene con la lista fija; se puede sacar o sumar gente solo para ese día.
     *
     * @param  Schema  $schema  Esquema vacío que entrega Filament.
     * @return Schema El esquema con los campos.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            // Dos columnas en la computadora, una en el celular.
            ->columns(['default' => 1, 'sm' => 2])
            ->components([
                // Feriado que se abre.
                DatePicker::make('fecha')
                    ->label('Feriado')
                    ->required()
                    // No tiene sentido invitar a un día que ya pasó.
                    ->minDate(today())
                    // Una sola apertura por día.
                    ->rule(fn (?HolidayOpening $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        // Otra apertura con la misma fecha.
                        if (HolidayOpening::query()->whereDate('fecha', $value)->whereKeyNot($record?->getKey())->exists()) {
                            $fail('Ya hay una apertura cargada para ese día.');
                        }
                    })
                    ->helperText('Ese día el QR no registra ingresos ni descuenta créditos, a nadie.')
                    ->columnSpanFull(),
                // Horario: selector de hora del navegador, más cómodo en el celular.
                TimePicker::make('desde')
                    ->label('Abre')
                    ->native()
                    ->seconds(false)
                    ->required(),
                TimePicker::make('hasta')
                    ->label('Cierra')
                    ->native()
                    ->seconds(false)
                    ->required()
                    ->after('desde')
                    ->validationMessages(['after' => 'Tiene que cerrar después de la hora en que abre.']),
                // Aclaración para los invitados.
                TextInput::make('nota')
                    ->label('Nota para los invitados')
                    ->placeholder('Ej.: No hay profe ese día.')
                    ->helperText('Opcional. Va en el WhatsApp y en el portal.')
                    ->maxLength(200)
                    ->columnSpanFull(),
                // Invitados de este día.
                Select::make('clients')
                    ->label('Invitados')
                    // Guarda las invitaciones; a los que ya estaban no les toca el aviso.
                    ->relationship('clients', 'apellido')
                    ->multiple()
                    // "Apellido, Nombre · DNI".
                    ->getOptionLabelFromRecordUsing(fn (Client $record): string => self::clientLabel($record))
                    ->searchable(['apellido', 'nombre', 'dni'])
                    // Arranca con la lista fija.
                    ->default(fn (): array => HolidayOpening::fixedListIds())
                    ->helperText('Viene con la lista fija. Los cambios valen solo para este día.')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Arma el listado de aperturas.
     *
     * Postcondiciones:
     * - Lista las aperturas de la más lejana a la más antigua, con horario, invitados y avisados.
     * - Tocar una fila abre sus invitados. Las que ya pasaron no se editan.
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public static function table(Table $table): Table
    {
        return $table
            // Cuenta invitados y avisados en la misma consulta.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'clients',
                'clients as avisados_count' => fn (Builder $query): Builder => $query->whereNotNull('client_holiday_opening.avisado_at'),
            ]))
            // En el celular cada apertura es una tarjeta.
            ->stackedOnMobile()
            ->emptyStateHeading('Todavía no hay aperturas')
            ->emptyStateDescription('Armá la lista fija y cargá el feriado en que vas a abrir.')
            // Al tocar una fila se ven sus invitados.
            ->recordUrl(fn (HolidayOpening $record): string => self::getUrl('guests', ['record' => $record]))
            ->columns([
                // Día, con el nombre debajo.
                TextColumn::make('fecha')
                    ->label('Feriado')
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    ->formatStateUsing(fn (HolidayOpening $record): string => ucfirst($record->dayLabel()).' de '.$record->fecha->year)
                    ->sortable(),
                // Horario.
                TextColumn::make('desde')
                    ->label('Horario')
                    ->formatStateUsing(fn (HolidayOpening $record): string => "{$record->desde} a {$record->hasta}"),
                // Cuántos están invitados.
                TextColumn::make('clients_count')
                    ->label('Invitados'),
                // A cuántos se les avisó.
                TextColumn::make('avisados_count')
                    ->label('Avisados'),
            ])
            ->defaultSort('fecha', 'desc')
            ->recordActions([
                // Corregir los datos o los invitados.
                self::editAction(),
                // Suspender la apertura.
                self::deleteAction(),
            ]);
    }

    /**
     * Acción "Editar", para el listado y para la pantalla de invitados.
     *
     * Postcondiciones:
     * - Abre el formulario en una ventana. No aparece si el día ya pasó.
     * - Si cambian la fecha, el horario o la nota, los avisos vuelven a pendiente (ver HolidayOpening).
     *
     * @return EditAction La acción.
     */
    public static function editAction(): EditAction
    {
        return EditAction::make()
            // El mismo formulario del alta.
            ->schema(fn (Schema $schema): Schema => self::form($schema))
            ->visible(fn (HolidayOpening $record): bool => ! $record->isPast())
            ->modalHeading('Editar apertura')
            ->modalDescription('Si cambiás la fecha, el horario o la nota, vas a tener que avisarles de nuevo a todos.')
            ->modalIcon(Heroicon::OutlinedPencilSquare)
            ->modalWidth(Width::TwoExtraLarge)
            ->modalFooterActionsAlignment(Alignment::End)
            ->extraModalWindowAttributes(['class' => 'orions-modal']);
    }

    /**
     * Acción "Borrar": suspende la apertura.
     *
     * Postcondiciones:
     * - Borra la apertura y sus invitaciones; los invitados dejan de verla. No les avisa nada.
     *
     * @return DeleteAction La acción.
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalHeading('Borrar apertura')
            // Lo que no se deshace solo: los mensajes ya enviados.
            ->modalDescription('Deja de aparecer en el portal de los invitados. A los que ya les avisaste por WhatsApp, avisales vos que se suspende.');
    }

    /**
     * Cómo se muestra un socio en los buscadores de invitados.
     *
     * @param  Client  $client  Socio.
     * @return string "Apellido, Nombre · DNI".
     */
    public static function clientLabel(Client $client): string
    {
        // El DNI distingue a dos personas con el mismo nombre.
        return "{$client->apellido}, {$client->nombre} · {$client->dni}";
    }

    /**
     * Páginas: el listado y los invitados de cada apertura.
     *
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ManageHolidayOpenings::route('/'),
            'guests' => HolidayOpeningGuests::route('/{record}/invitados'),
        ];
    }
}
