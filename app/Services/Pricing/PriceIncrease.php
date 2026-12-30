<?php

namespace App\Services\Pricing;

use App\Enums\PriceTargetEnum;
use App\Models\Plan;
use App\Services\Kiosk\SaleQuote;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Aumento de precios en lote: la misma cuenta para la vista previa y para guardar.
 *
 * Se trabaja sobre una foto de los precios (snapshot()), sacada al abrir la ventana. Al guardar se
 * comprueba que nadie los haya cambiado en el medio: así lo que queda es exactamente lo que se vio.
 * Toda la cuenta es en centavos enteros, sin decimales que arrastren errores.
 */
class PriceIncrease
{
    /** Redondeos que se ofrecen: valor en pesos => texto (0 = sin redondeo). */
    public const array ROUNDINGS = [0 => 'Sin redondeo', 100 => 'A $ 100', 500 => 'A $ 500', 1000 => 'A $ 1.000'];

    /** Aumento máximo por vez, en porcentaje: frena un cero de más. */
    public const int MAX_PERCENT = 500;

    // Tope que entra en la columna decimal(10,2), en centavos.
    private const int MAX_CENTS = 9999999999;

    /**
     * Foto de los precios actuales de unos planes.
     *
     * Precondiciones:
     * - $plans son planes guardados.
     *
     * Postcondiciones:
     * - Devuelve una fila por plan, con su nombre y sus precios en centavos (cash null si no tiene
     *   precio en efectivo). No modifica nada.
     *
     * @param  iterable<Plan>  $plans  Planes elegidos.
     * @return list<array{id: int, name: string, list: int, cash: int|null}>
     */
    public function snapshot(iterable $plans): array
    {
        // Filas de la foto.
        $rows = [];

        // Pasa cada plan a centavos.
        foreach ($plans as $plan) {
            $rows[] = [
                'id' => (int) $plan->getKey(),
                'name' => $plan->nombre,
                'list' => SaleQuote::toCents($plan->precio),
                // Sin precio en efectivo sigue siendo null, no 0.
                'cash' => $plan->precio_efectivo === null ? null : SaleQuote::toCents($plan->precio_efectivo),
            ];
        }

        return $rows;
    }

    /**
     * Calcula los precios nuevos, sin guardar nada.
     *
     * Precondiciones:
     * - $snapshot viene de snapshot().
     * - $percent es mayor que 0 y hasta MAX_PERCENT, con hasta 2 decimales.
     * - $rounding es una de las claves de ROUNDINGS.
     *
     * Postcondiciones:
     * - Devuelve las mismas filas con new_list y new_cash, en centavos. El precio que no se aumenta
     *   queda igual, y un plan sin precio en efectivo sigue sin tenerlo.
     * - El redondeo va al múltiplo más cercano; si eso no llega a aumentar el precio, va al de
     *   arriba. Un aumento nunca baja un precio ni lo deja igual (salvo uno en $ 0, que sigue en $ 0).
     * - Si alguna precondición no se cumple, o un precio nuevo no entra en la base, lanza la excepción.
     * - No modifica nada.
     *
     * @param  list<array{id: int, name: string, list: int, cash: int|null}>  $snapshot  Precios actuales.
     * @param  string|int|float|null  $percent  Porcentaje de aumento.
     * @param  int  $rounding  Redondeo en pesos (0 = sin redondeo).
     * @param  PriceTargetEnum  $target  A qué precios se aplica.
     * @return list<array{id: int, name: string, list: int, cash: int|null, new_list: int, new_cash: int|null}>
     *
     * @throws InvalidArgumentException Si el porcentaje o el redondeo no son válidos, o un precio se pasa del máximo.
     */
    public function quote(array $snapshot, string|int|float|null $percent, int $rounding, PriceTargetEnum $target): array
    {
        // El porcentaje, en centésimos de punto: 12,5 % => 1250.
        $points = is_numeric($percent) ? (int) round(((float) $percent) * 100) : 0;
        if ($points <= 0 || $points > self::MAX_PERCENT * 100) {
            // Corta sin calcular nada.
            throw new InvalidArgumentException('Escribí un porcentaje mayor que 0 y hasta '.self::MAX_PERCENT.'.');
        }

        // Solo los redondeos que se ofrecen.
        if (! array_key_exists($rounding, self::ROUNDINGS)) {
            // Corta sin calcular nada.
            throw new InvalidArgumentException('Elegí un redondeo de la lista.');
        }

        // Calcula cada plan.
        return array_map(function (array $row) use ($points, $rounding, $target): array {
            // El precio de lista, si corresponde.
            $row['new_list'] = $target === PriceTargetEnum::Cash ? $row['list'] : $this->increase($row['list'], $points, $rounding * 100);
            // El precio en efectivo, si corresponde y lo tiene.
            $row['new_cash'] = $target === PriceTargetEnum::List || $row['cash'] === null ? $row['cash'] : $this->increase($row['cash'], $points, $rounding * 100);

            return $row;
        }, array_values($snapshot));
    }

    /**
     * Guarda los precios nuevos de todos los planes, o de ninguno.
     *
     * Precondiciones:
     * - Las mismas de quote(), con la misma foto que se usó para la vista previa.
     * - Quien llama ya comprobó que la persona es administradora (ver PlanPolicy::increasePrices()).
     *
     * Postcondiciones:
     * - Cada plan queda con el precio que devuelve quote() para esos datos.
     * - Los pagos y las membresías no cambian; el próximo cobro sugiere el precio nuevo.
     * - Si algún precio cambió desde la foto, o un plan ya no existe, lanza la excepción y no guarda
     *   ninguno. Los planes se bloquean mientras tanto.
     *
     * @param  list<array{id: int, name: string, list: int, cash: int|null}>  $snapshot  Precios que se mostraron.
     * @param  string|int|float|null  $percent  Porcentaje de aumento.
     * @param  int  $rounding  Redondeo en pesos (0 = sin redondeo).
     * @param  PriceTargetEnum  $target  A qué precios se aplica.
     * @return int Cuántos planes cambiaron de precio.
     *
     * @throws InvalidArgumentException Si los datos no son válidos o los precios cambiaron en el medio.
     */
    public function apply(array $snapshot, string|int|float|null $percent, int $rounding, PriceTargetEnum $target): int
    {
        // La misma cuenta que la vista previa.
        $rows = $this->quote($snapshot, $percent, $rounding, $target);

        // Todo o nada.
        return DB::transaction(function () use ($rows): int {
            // Relee los planes y los bloquea hasta terminar (también los dados de baja, si se eligieron).
            $plans = Plan::withTrashed()->whereKey(array_column($rows, 'id'))->lockForUpdate()->get()->keyBy('id');
            // Cuántos cambian.
            $changed = 0;

            foreach ($rows as $row) {
                // Plan de la fila.
                $plan = $plans->get($row['id']);
                // Precios de ahora, para comparar con los que se mostraron.
                $current = $plan === null ? null : $this->snapshot([$plan])[0];

                // Alguien lo cambió después de abrir la ventana: no se pisa.
                if ($current === null || $current['list'] !== $row['list'] || $current['cash'] !== $row['cash']) {
                    // Deshace todo.
                    throw new InvalidArgumentException("Los precios de \"{$row['name']}\" cambiaron mientras tanto. Cerrá la ventana y volvé a empezar.");
                }

                // Precios nuevos, de centavos a pesos con 2 decimales.
                $plan->precio = self::toPesos($row['new_list']);
                $plan->precio_efectivo = $row['new_cash'] === null ? null : self::toPesos($row['new_cash']);

                // Cuenta solo los que cambian (por ejemplo, no un plan sin precio en efectivo).
                $changed += $plan->isDirty(['precio', 'precio_efectivo']) ? 1 : 0;
                $plan->save();
            }

            return $changed;
        });
    }

    /**
     * Aumenta un precio y lo redondea.
     *
     * @param  int  $cents  Precio actual, en centavos.
     * @param  int  $points  Porcentaje en centésimos de punto (1250 = 12,5 %).
     * @param  int  $step  Múltiplo al que se redondea, en centavos (0 = sin redondeo).
     * @return int Precio nuevo, en centavos.
     *
     * @throws InvalidArgumentException Si no entra en la columna.
     */
    private function increase(int $cents, int $points, int $step): int
    {
        // Un precio en 0 (un plan sin cargo) sigue en 0.
        if ($cents === 0) {
            return 0;
        }

        // Aumento redondeado al centavo.
        $new = intdiv($cents * (10000 + $points) + 5000, 10000);

        // Redondeo al múltiplo más cercano.
        if ($step > 0) {
            $new = intdiv($new + intdiv($step, 2), $step) * $step;
        }

        // El redondeo se comió el aumento: va al primer múltiplo mayor que el precio actual.
        if ($new <= $cents) {
            $unit = max(1, $step);
            $new = (intdiv($cents, $unit) + 1) * $unit;
        }

        // Tope de la columna.
        if ($new > self::MAX_CENTS) {
            throw new InvalidArgumentException('Con ese aumento, un precio se pasa del máximo que acepta el sistema.');
        }

        return $new;
    }

    /**
     * Pasa centavos a pesos con 2 decimales, sin punto flotante.
     *
     * @param  int  $cents  Importe en centavos.
     * @return string Por ejemplo "25000.50".
     */
    private static function toPesos(int $cents): string
    {
        // Parte entera y centavos por separado.
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
