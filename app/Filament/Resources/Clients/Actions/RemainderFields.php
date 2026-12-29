<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Services\Kiosk\SaleQuote;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Number;

/**
 * Campos que aparecen al cobrar menos de lo que corresponde: qué pasa con lo que falta y, si lo
 * queda debiendo, cuándo lo paga.
 *
 * Los comparten el cobro (RegisterPaymentAction) y el alta de la membresía (ListClients). Los dos
 * formularios tienen que tener un campo "monto" que avise al servidor al cambiar.
 */
final class RemainderFields
{
    // Opción "Queda debiendo": lo que falta se guarda como saldo.
    public const string OWES = 'debe';

    // Opción "Es un descuento": lo que falta no se reclama.
    public const string DISCOUNT = 'descuento';

    // Días que se proponen para pagar el resto.
    private const int DEFAULT_DAYS = 7;

    /**
     * Arma los dos campos.
     *
     * Precondiciones:
     * - $total y $canDiscount pueden pedir lo mismo que cualquier closure de un campo de Filament (Get
     *   $get, el registro, etc.).
     * - $total devuelve cuánto habría que pagar para no deber nada,
     *   o null si ese pago no puede dejar resto.
     * - $canDiscount dice si se puede elegir que la diferencia sea un descuento. Al
     *   cobrar un saldo no: lo que falta se sigue debiendo.
     *
     * Postcondiciones:
     * - Los campos solo se muestran (y se envían) si el monto escrito es menor al total.
     * - "saldo_vence" llega en los datos del formulario únicamente si queda debiendo: si no está,
     *   no hay saldo que anotar.
     *
     * @param  Closure(mixed...): ?string  $total
     * @param  Closure(mixed...): bool  $canDiscount
     * @return array<Component>
     */
    public static function make(Closure $total, Closure $canDiscount): array
    {
        // Lo que falta pagar con el monto escrito, en centavos (0 si no falta nada).
        $missing = fn (Field $component, Get $get): int => self::missingCents($component->evaluate($total), $get('monto'));

        // Devuelve los campos en orden.
        return [
            // Qué pasa con la diferencia.
            ToggleButtons::make('resto')
                // Dice cuánto falta.
                ->label(fn (Field $component, Get $get): string => 'Faltan '.self::money($missing($component, $get)))
                // Las dos posibilidades.
                ->options([self::OWES => 'Queda debiendo', self::DISCOUNT => 'Es un descuento'])
                // Lo habitual es el pago en partes.
                ->default(self::OWES)
                // Botones uno al lado del otro.
                ->inline()
                // Obligatorio cuando se muestra.
                ->required()
                // Avisa al servidor apenas cambia, para mostrar u ocultar la fecha.
                ->live()
                // Solo si falta algo y la diferencia puede ser un descuento.
                ->visible(fn (Field $component, Get $get): bool => $missing($component, $get) > 0 && $component->evaluate($canDiscount)),
            // Cuándo paga lo que falta.
            DatePicker::make('saldo_vence')
                // Texto del campo.
                ->label('¿Cuándo paga el resto?')
                // Dice cuánto va a quedar debiendo.
                ->helperText(fn (Field $component, Get $get): string => 'Queda debiendo '.self::money($missing($component, $get)).'. Puede entrenar igual.')
                // Propone la semana que viene.
                ->default(self::defaultDueDate())
                // No puede ser una fecha pasada.
                ->minDate(today())
                // Obligatoria cuando se muestra.
                ->required()
                // Solo si queda debiendo.
                ->visible(fn (Field $component, Get $get): bool => $missing($component, $get) > 0 && (! $component->evaluate($canDiscount) || $get('resto') === self::OWES)),
        ];
    }

    /**
     * Fecha que se propone para pagar el resto.
     *
     * Postcondiciones:
     * - Devuelve la fecha de dentro de DEFAULT_DAYS días, como Y-m-d.
     */
    public static function defaultDueDate(): string
    {
        // De hoy en una semana.
        return today()->addDays(self::DEFAULT_DAYS)->toDateString();
    }

    /**
     * Calcula lo que falta para llegar al total.
     *
     * Postcondiciones:
     * - Devuelve los centavos que faltan, o 0 si no hay total, el monto no es un número positivo o
     *   lo cubre. No modifica nada.
     */
    private static function missingCents(?string $total, mixed $amount): int
    {
        // Sin total, o con el monto vacío o inválido, no se pregunta nada todavía.
        if ($total === null || ! is_numeric($amount) || (float) $amount <= 0) {
            // No falta nada que mostrar.
            return 0;
        }

        // Diferencia, sin bajar de cero.
        return max(0, SaleQuote::toCents($total) - SaleQuote::toCents($amount));
    }

    /**
     * Formatea centavos en pesos argentinos.
     */
    private static function money(int $cents): string
    {
        // Por ejemplo "$ 20.000,00".
        return (string) Number::currency($cents / 100, in: 'ARS', locale: 'es_AR');
    }
}
