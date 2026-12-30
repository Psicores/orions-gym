{{--
    Rutina completa, de solo lectura, en la ventana "Ver" de la pestaña Rutina de la ficha (ver
    ClientRoutinesRelationManager). Recibe $routine con days.lines.exercise cargados. Estilos
    .rutina-* en filament/admin/styles.blade.php.
--}}
<div class="rutina">
    @if (filled($routine->objetivo) || filled($routine->notas))
        <p class="rutina-meta">
            @if (filled($routine->objetivo))
                <strong>Objetivo:</strong> {{ $routine->objetivo }}
            @endif
            @if (filled($routine->notas))
                <span class="rutina-notas">{{ $routine->notas }}</span>
            @endif
        </p>
    @endif

    @forelse ($routine->days as $day)
        <section class="rutina-dia">
            <h3>{{ $day->nombre }}</h3>

            @if ($day->lines->isEmpty())
                <p class="rutina-vacia">Sin ejercicios cargados.</p>
            @else
                <ol>
                    @foreach ($day->lines as $line)
                        <li>
                            <span class="rutina-ejercicio">
                                {{ $line->exercise->nombre }}
                                @if ($line->exercise->trashed())
                                    <em>(dado de baja)</em>
                                @endif
                            </span>
                            <span class="rutina-detalle">
                                {{ collect([
                                    $line->series ? $line->series.' × '.($line->repeticiones ?? '—') : $line->repeticiones,
                                    $line->descanso ? 'descanso '.$line->descanso : null,
                                    $line->carga,
                                ])->filter()->implode(' · ') }}
                            </span>
                            @if (filled($line->nota))
                                <span class="rutina-nota">{{ $line->nota }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @empty
        <p class="rutina-vacia">Sin días cargados.</p>
    @endforelse
</div>
