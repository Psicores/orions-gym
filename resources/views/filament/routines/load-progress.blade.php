{{--
    Progreso del socio, en la ventana "Progreso" de la pestaña Rutina de la ficha (ver
    ClientRoutinesRelationManager). Recibe $rows (App\Services\Routines\LoadProgress::forClient),
    $recentDays (días hechos en los últimos 30) y $lastSession (el último día hecho, o null).
    Estilos .rutina-* en filament/admin/styles.blade.php.
--}}
@php
    $kg = fn (float $value): string => str_replace('.', ',', (string) $value).' kg';
@endphp

<div class="rutina">
    <p class="rutina-meta">
        <span><strong>{{ $recentDays }}</strong> {{ $recentDays === 1 ? 'día hecho' : 'días hechos' }} en los últimos 30 días.</span>
        @if ($lastSession)
            <span class="rutina-notas">Último: {{ $lastSession->dia_nombre }}, el {{ $lastSession->fecha->format('d/m/Y') }}.</span>
        @endif
    </p>

    @if ($rows === [])
        <p class="rutina-vacia">Todavía no anotó cargas. Las anota desde "Mi rutina" en su celular, al marcar un día como hecho.</p>
    @else
        <table class="rutina-progreso">
            <thead>
                <tr>
                    <th>Ejercicio</th>
                    <th>Evolución</th>
                    <th>Primera</th>
                    <th>Última</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>
                            {{ $row['exercise']->nombre }}
                            <span class="rutina-notas">{{ count($row['points']) }} {{ count($row['points']) === 1 ? 'registro' : 'registros' }}</span>
                        </td>
                        <td>
                            <svg viewBox="0 0 120 32" width="120" height="32" role="img" aria-label="Evolución de {{ $row['exercise']->nombre }}">
                                <title>{{ collect($row['points'])->map(fn ($point) => $point[0]->format('d/m').': '.$kg($point[1]))->implode(' · ') }}</title>
                                <polyline points="{{ \App\Services\Routines\LoadProgress::sparkline($row['points']) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                            </svg>
                        </td>
                        <td>{{ $kg($row['first']) }} <span class="rutina-notas">{{ $row['points'][0][0]->format('d/m') }}</span></td>
                        <td>
                            {{ $kg($row['last']) }}
                            @if ($row['delta'] != 0)
                                <span @class(['rutina-sube' => $row['delta'] > 0, 'rutina-notas' => $row['delta'] < 0])>
                                    ({{ $row['delta'] > 0 ? '+' : '−' }}{{ $kg(abs($row['delta'])) }})
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
