<?php

namespace App\Filament\Resources\Plans\Actions;

use App\Enums\PriceTargetEnum;
use App\Models\Plan;
use App\Services\Pricing\PriceIncrease;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Acción masiva "Aumentar precios" del listado de planes, con vista previa antes de confirmar.
 *
 * La cuenta está en App\Services\Pricing\PriceIncrease. Solo para administradores.
 */
class IncreasePricesBulkAction extends BulkAction
{
    /**
     * Nombre interno de la acción (Filament lo usa para identificarla en la página).
     *
     * Postcondiciones:
     * - Devuelve "increasePrices", así IncreasePricesBulkAction::make() no necesita nombre.
     *
     * @return string|null Nombre por defecto de la acción.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'increasePrices';
    }

    /**
     * Configura el botón, el modal y la lógica de la acción.
     *
     * Precondiciones:
     * - Se monta en una tabla de Plan.
     *
     * Postcondiciones:
     * - Solo la ve un administrador.
     * - El modal pide porcentaje, redondeo y a qué precios se aplica, y muestra el precio actual y
     *   el nuevo de cada plan elegido, que se recalculan al cambiar un dato.
     * - Al confirmar guarda exactamente esos precios. Si no se puede, dice por qué y no guarda ninguno.
     */
    protected function setUp(): void
    {
        // Configuración base de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Aumentar precios')
            // Flecha hacia arriba.
            ->icon(Heroicon::OutlinedArrowTrendingUp)
            // Solo administradores.
            ->visible(fn (): bool => Gate::allows('increasePrices', Plan::class))
            // Título del modal.
            ->modalHeading('Aumentar precios')
            // Qué cambia y qué no.
            ->modalDescription('Los precios nuevos se sugieren en los próximos cobros. Los pagos y las membresías que ya existen no cambian.')
            // Ícono del modal.
            ->modalIcon(Heroicon::OutlinedArrowTrendingUp)
            // Entra la tabla de la vista previa.
            ->modalWidth(Width::TwoExtraLarge)
            // Botones del pie alineados a la derecha.
            ->modalFooterActionsAlignment(Alignment::End)
            // Cabecera en el color principal (ver resources/views/filament/admin/styles.blade.php).
            ->extraModalWindowAttributes(['class' => 'orions-modal'])
            // Texto del botón que confirma (corto: en el celular va al lado de Cancelar).
            ->modalSubmitActionLabel('Guardar')
            // Valores iniciales, con la foto de los precios de los planes elegidos.
            ->fillForm(fn (Collection $records): array => [
                'porcentaje' => null,
                'redondeo' => 100,
                'precios' => PriceTargetEnum::Both->value,
                'actuales' => app(PriceIncrease::class)->snapshot($records->sortBy('nombre')),
            ])
            // Campos del modal.
            ->schema([
                // Foto de los precios al abrir (no se ve).
                Hidden::make('actuales'),
                // Los tres datos; en el celular, uno debajo del otro.
                Grid::make(['default' => 1, 'sm' => 3])
                    ->schema([
                        // Cuánto aumentan.
                        TextInput::make('porcentaje')
                            ->label('Aumento')
                            ->suffix('%')
                            ->placeholder('Ej.: 15')
                            // Con decimales, por ejemplo 12,5.
                            ->numeric()
                            ->step(0.01)
                            ->minValue(0.01)
                            ->maxValue(PriceIncrease::MAX_PERCENT)
                            ->required()
                            // Recalcula la vista previa al dejar de escribir.
                            ->live(debounce: 400),
                        // Para que no queden precios raros.
                        Select::make('redondeo')
                            ->label('Redondeo')
                            ->options(PriceIncrease::ROUNDINGS)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),
                        // Lista, efectivo o los dos.
                        Select::make('precios')
                            ->label('Se aplica a')
                            ->options(PriceTargetEnum::class)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),
                    ]),
                // Precio actual y nuevo de cada plan.
                View::make('filament.admin.price-increase-preview')
                    ->viewData(fn (Get $get): array => self::preview($get('actuales') ?? [], $get('porcentaje'), $get('redondeo'), $get('precios'))),
            ])
            // Lógica al confirmar.
            ->action(function (array $data): void {
                // Otra pestaña pudo cambiar el rol: se vuelve a mirar el permiso.
                abort_unless(Gate::allows('increasePrices', Plan::class), 403);

                // Intenta guardarlos; el servicio comprueba que nadie los haya cambiado.
                try {
                    $changed = app(PriceIncrease::class)->apply($data['actuales'], $data['porcentaje'], (int) $data['redondeo'], self::target($data['precios']));
                } catch (InvalidArgumentException $exception) {
                    // Por ejemplo, otro administrador editó un plan recién.
                    Notification::make()->title('No se guardó ningún precio')->body($exception->getMessage())->warning()->send();

                    return;
                }

                // Confirma cuántos cambiaron (ninguno, si solo se pidió efectivo y ninguno lo tiene).
                Notification::make()
                    ->title(match ($changed) {
                        0 => 'Ningún precio cambió',
                        1 => 'Precio actualizado en 1 plan',
                        default => "Precios actualizados en {$changed} planes",
                    })
                    ->status($changed === 0 ? 'warning' : 'success')
                    ->send();
            })
            // Deja de tener filas elegidas, para no aumentar dos veces sin querer.
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Datos de la vista previa.
     *
     * Precondiciones:
     * - $snapshot viene de PriceIncrease::snapshot(); el resto puede estar vacío mientras se completa.
     *
     * Postcondiciones:
     * - Devuelve las filas con los precios nuevos o, si todavía no se pueden calcular, sin ellos y
     *   con el motivo en error (null si solo falta escribir el porcentaje). No modifica nada.
     *
     * @param  list<array{id: int, name: string, list: int, cash: int|null}>  $snapshot  Precios actuales.
     * @param  mixed  $percent  Porcentaje escrito.
     * @param  mixed  $rounding  Redondeo elegido.
     * @param  mixed  $target  A qué precios se aplica.
     * @return array{rows: list<array<string, mixed>>, error: string|null}
     */
    private static function preview(array $snapshot, mixed $percent, mixed $rounding, mixed $target): array
    {
        // Todavía no escribió el porcentaje: solo los precios actuales.
        if (blank($percent)) {
            return ['rows' => $snapshot, 'error' => null];
        }

        // La misma cuenta que se usa al guardar.
        try {
            return ['rows' => app(PriceIncrease::class)->quote($snapshot, $percent, (int) $rounding, self::target($target)), 'error' => null];
        } catch (InvalidArgumentException $exception) {
            // Qué hay que corregir.
            return ['rows' => $snapshot, 'error' => $exception->getMessage()];
        }
    }

    /**
     * Pasa la opción elegida a su caso del enum (Filament puede entregarla de las dos formas).
     *
     * @param  mixed  $value  Caso o su valor de texto.
     * @return PriceTargetEnum El caso (los dos precios, si vino vacío).
     */
    private static function target(mixed $value): PriceTargetEnum
    {
        // Ya convertida, o por su texto.
        return $value instanceof PriceTargetEnum ? $value : (PriceTargetEnum::tryFrom((string) $value) ?? PriceTargetEnum::Both);
    }
}
