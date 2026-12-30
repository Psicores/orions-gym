<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Clients\Actions\BirthdayGreetingAction;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Client;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Lista "Cumplen años hoy" del inicio, con el botón para saludar por WhatsApp a quien aceptó
 * novedades.
 *
 * Si no cumple nadie, el widget no aparece (ver canView()).
 */
class TodayBirthdays extends TableWidget
{
    // Al final, después de "Para cobrar" (2) y del stock bajo (3), que son más urgentes.
    protected static ?int $sort = 4;

    // Ocupa todo el ancho del inicio.
    protected int|string|array $columnSpan = 'full';

    /**
     * Indica si el widget se muestra.
     *
     * Precondiciones:
     * - La app está en hora argentina, así "hoy" es el del gimnasio.
     *
     * Postcondiciones:
     * - true solo si hoy cumple años al menos un socio de Client::birthdayToday(). No modifica nada.
     *
     * @return bool true si hay a quién saludar.
     */
    public static function canView(): bool
    {
        // Sin cumpleaños, no ocupa lugar.
        return Client::query()->birthdayToday()->exists();
    }

    /**
     * Arma la tabla de los socios que cumplen años hoy.
     *
     * Precondiciones:
     * - Existe la tabla clients.
     *
     * Postcondiciones:
     * - Lista los socios de Client::birthdayToday() por apellido, con los años que cumplen.
     * - "Saludar" aparece solo en quienes aceptaron novedades y tienen un celular válido.
     * - Hacer clic en la fila abre la ficha. No modifica datos.
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public function table(Table $table): Table
    {
        // Devuelve la tabla recibida con consulta, columnas y acciones cargadas.
        return $table
            // Título de la lista.
            ->heading('Cumplen años hoy')
            // En el celular cada socio es una tarjeta (ver .orions-stack-* en filament/admin/styles.blade.php).
            ->stackedOnMobile()
            // Socios a mostrar.
            ->query(Client::query()->birthdayToday())
            // Al hacer clic en una fila se abre la ficha del cliente.
            ->recordUrl(fn (Client $record): string => ClientResource::getUrl('view', ['record' => $record]))
            // Columnas de la tabla.
            ->columns([
                // Socio.
                TextColumn::make('apellido')
                    // Encabezado de la columna.
                    ->label('Cliente')
                    // En el celular es el título de la tarjeta.
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    // Muestra "Apellido, Nombre".
                    ->formatStateUsing(fn (Client $record): string => "{$record->apellido}, {$record->nombre}"),
                // Cuántos cumple.
                TextColumn::make('fecha_nacimiento')
                    // Encabezado de la columna.
                    ->label('Cumple')
                    // Por año, no por edad: a quien nació un 29/02 se lo saluda el 28 si no es bisiesto.
                    ->formatStateUsing(fn (Client $record): string => (today()->year - $record->fecha_nacimiento->year).' años'),
                // Estado del cliente.
                TextColumn::make('estado')
                    // Encabezado de la columna.
                    ->label('Estado')
                    // Como etiqueta de color.
                    ->badge(),
            ])
            // Por apellido.
            ->defaultSort('apellido')
            // Acciones de cada fila.
            ->recordActions([
                // Saludo por WhatsApp.
                BirthdayGreetingAction::make(),
            ])
            // Son pocos: sin páginas.
            ->paginated(false);
    }
}
