{{--
    Vista previa de "Aumentar precios" (ver App\Filament\Resources\Plans\Actions\IncreasePricesBulkAction).
    Recibe $rows (precios en centavos; new_list y new_cash solo si ya se pudieron calcular) y $error.
    Estilos .orions-sale-table en resources/views/filament/admin/styles.blade.php.
--}}
@php
    // Pesos argentinos; los centavos solo si hay.
    $pesos = fn (int $cents): string => '$ '.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', '.');
    // Algún plan quedaría más caro en efectivo que de lista: se avisa, no se impide.
    $efectivoMasCaro = collect($rows)->contains(fn (array $row): bool => isset($row['new_cash']) && $row['new_cash'] > $row['new_list']);
@endphp

<div aria-live="polite">
    <table class="orions-sale-table">
        <thead>
            <tr>
                <th>Plan</th>
                <th>Lista</th>
                <th>Efectivo</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    @foreach (['list', 'cash'] as $price)
                        <td>
                            @if ($row[$price] === null)
                                —
                            @elseif (isset($row["new_{$price}"]) && $row["new_{$price}"] !== $row[$price])
                                <s>{{ $pesos($row[$price]) }}</s>
                                <strong>{{ $pesos($row["new_{$price}"]) }}</strong>
                            @else
                                {{ $pesos($row[$price]) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($error)
        <p class="orions-sale-void" style="margin-top: 0.75rem">{{ $error }}</p>
    @elseif ($efectivoMasCaro)
        <p class="orions-sale-void" style="margin-top: 0.75rem">Ojo: algún plan quedaría más caro en efectivo que de lista.</p>
    @endif
</div>
