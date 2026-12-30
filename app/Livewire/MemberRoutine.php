<?php

namespace App\Livewire;

use App\Models\Client;
use App\Models\Routine;
use App\Models\RoutineDay;
use App\Models\RoutineSession;
use App\Models\RoutineSessionEntry;
use App\Services\Routines\LoadProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Mi rutina" del portal del socio: la rutina activa, un día a la vez, pensada
 * para mirarla con el celular en la mano mientras entrena.
 *
 * Arriba, los días como botones (bajan de renglón: nunca hay que desplazarse de costado); abajo,
 * los ejercicios del día elegido con su foto, series y repeticiones, descanso, carga, nota,
 * indicaciones y el video de YouTube (se carga solo si el socio lo pide).
 *
 * Progreso: arranca en el día que le toca (el siguiente al último que hizo); en cada ejercicio
 * puede anotar la carga que usó, y al final marca el día como hecho.
 *
 * La segunda pestaña, "Mi progreso", muestra el histórico de esas cargas por ejercicio, de todas sus
 * rutinas: también lo ve quien ya no tiene una activa.
 */
#[Layout('layouts::member')]
#[Title('Mi rutina')]
class MemberRoutine extends Component
{
    /** Día elegido (id de routine_days); queda en la dirección para volver al mismo día. */
    #[Url(as: 'dia')]
    public ?int $day = null;

    /** Pestaña: "rutina" o "progreso"; queda en la dirección. Cualquier otro valor es "rutina". */
    #[Url(as: 'ver')]
    public string $tab = 'rutina';

    /** Cargas que anota el socio: [id de renglón => kg]. */
    public array $loads = [];

    /**
     * Prepara la pantalla al abrirla.
     *
     * Precondiciones:
     * - Hay un socio con sesión en el guard "client".
     *
     * Postcondiciones:
     * - Las cargas arrancan con lo que ya anotó hoy en el día que se muestra (vacías si nada).
     */
    public function mount(): void
    {
        // Cargas de hoy del día que se muestra.
        $this->fillLoads($this->currentDay($this->activeRoutine()));
    }

    /**
     * Elige el día a mostrar.
     *
     * Precondiciones:
     * - $dayId es un día de la rutina activa del socio (si no, se muestra el que toca).
     *
     * Postcondiciones:
     * - La pantalla muestra ese día, con las cargas que ya anotó hoy en él.
     *
     * @param  int  $dayId  Id del día.
     */
    public function selectDay(int $dayId): void
    {
        // Día a mostrar.
        $this->day = $dayId;
        // Sus cargas de hoy.
        $this->fillLoads($this->currentDay($this->activeRoutine()));
    }

    /**
     * Marca como hecho hoy el día que se está mostrando, con las cargas anotadas.
     *
     * Precondiciones:
     * - $dayId es un día de la rutina activa del socio; si no, no hace nada.
     *
     * Postcondiciones:
     * - Si alguna carga no es un número entre 0 y 999 kg, muestra el error y no guarda nada.
     * - Si no, queda el registro de hoy para ese día con esas cargas (ver RoutineSession::record())
     *   y la pantalla se queda en ese día.
     *
     * @param  int  $dayId  Id del día hecho.
     */
    public function markDone(int $dayId): void
    {
        // El día tiene que ser de la rutina activa de este socio.
        $day = $this->activeRoutine()?->days->firstWhere('id', $dayId);
        if ($day === null) {
            return;
        }

        try {
            // Guarda el día hecho con las cargas de sus renglones.
            RoutineSession::record($this->client(), $day, $this->loads);
        } catch (InvalidArgumentException) {
            // Una carga mal escrita: avisa y no guarda.
            $this->addError('loads', 'Revisá las cargas: tienen que ser números en kg (por ejemplo 22,5).');

            return;
        }

        // Se queda en el día que acaba de hacer.
        $this->resetErrorBag();
        $this->day = $day->id;
    }

    /**
     * Arma la pantalla con la rutina activa del socio que tiene la sesión iniciada.
     *
     * Precondiciones:
     * - Hay un socio con sesión en el guard "client" (lo garantiza la ruta).
     *
     * Postcondiciones:
     * - La vista recibe $routine (la activa con días, renglones y ejercicios, o null), $current
     *   (el día elegido si es de esa rutina; si no, el que toca), $doneToday (si ese día ya está
     *   marcado hoy) y $lastLoads ([id de ejercicio => última carga anotada antes de hoy]).
     * - En la pestaña "progreso" recibe además $progress (ver LoadProgress::forClient(), con lo que
     *   entrenó hace menos primero) y $recentDays (días hechos en los últimos 30); si no, null.
     * - Nunca muestra datos de otro socio. No modifica nada.
     *
     * @return View La vista livewire.member-routine.
     */
    public function render(): View
    {
        // Rutina activa y día a mostrar.
        $routine = $this->activeRoutine();
        $current = $this->currentDay($routine);
        // El histórico se calcula solo si lo está mirando.
        $showsProgress = $this->tab === 'progreso';

        // Devuelve la vista.
        return view('livewire.member-routine', [
            'routine' => $routine,
            'current' => $current,
            // Si ya marcó hoy este día.
            'doneToday' => $current !== null && $this->client()->routineSessions()
                ->where('routine_day_id', $current->id)
                ->whereDate('fecha', today())
                ->exists(),
            // Última carga de cada ejercicio del día, anotada antes de hoy.
            'lastLoads' => $current === null ? [] : $this->lastLoads($current->lines->pluck('exercise_id')->all()),
            // Histórico por ejercicio, del que entrenó hace menos al que dejó.
            'progress' => $showsProgress
                ? collect(LoadProgress::forClient($this->client()))->sortByDesc(fn (array $row): string => end($row['points'])[0]->toDateString())->values()
                : null,
            // Constancia del último mes.
            'recentDays' => $showsProgress ? $this->client()->routineSessions()->whereDate('fecha', '>', today()->subDays(30))->count() : null,
        ]);
    }

    /**
     * Socio con la sesión iniciada.
     */
    private function client(): Client
    {
        /** @var Client $client */
        $client = Auth::guard('client')->user();

        return $client;
    }

    /**
     * Rutina activa del socio con días, renglones y ejercicios, o null.
     */
    private function activeRoutine(): ?Routine
    {
        // La activa, con todo lo que muestra la pantalla.
        return $this->client()->activeRoutine()->with('days.lines.exercise')->first();
    }

    /**
     * Día a mostrar: el elegido si es de la rutina; si no, el que toca.
     */
    private function currentDay(?Routine $routine): ?RoutineDay
    {
        // Sin rutina no hay día.
        if ($routine === null) {
            return null;
        }

        // El elegido, o el siguiente al último hecho.
        return $routine->days->firstWhere('id', $this->day) ?? $routine->nextDay();
    }

    /**
     * Pone en el formulario las cargas que ya anotó hoy en ese día.
     *
     * Postcondiciones:
     * - $loads queda [id de renglón => kg] con lo anotado hoy (vacío si no marcó el día).
     */
    private function fillLoads(?RoutineDay $day): void
    {
        // Registro de hoy de ese día, si existe.
        $session = $day === null ? null : $this->client()->routineSessions()
            ->where('routine_day_id', $day->id)
            ->whereDate('fecha', today())
            ->with('entries')
            ->first();

        // Cargas por renglón, sin ceros de más ("22.50" → "22.5").
        $this->loads = $session === null ? [] : $session->entries
            ->filter(fn (RoutineSessionEntry $entry): bool => $entry->routine_line_id !== null)
            ->mapWithKeys(fn (RoutineSessionEntry $entry): array => [$entry->routine_line_id => (string) (float) $entry->carga_kg])
            ->all();
    }

    /**
     * Última carga anotada antes de hoy de cada ejercicio indicado.
     *
     * @param  list<int>  $exerciseIds  Ejercicios.
     * @return array<int, float> [id de ejercicio => kg].
     */
    private function lastLoads(array $exerciseIds): array
    {
        // Cargas del socio de esos ejercicios, de antes de hoy, de la más nueva a la más vieja.
        $entries = RoutineSessionEntry::query()
            ->join('routine_sessions', 'routine_sessions.id', '=', 'routine_session_entries.routine_session_id')
            ->where('routine_sessions.client_id', $this->client()->getKey())
            ->whereDate('routine_sessions.fecha', '<', today())
            ->whereIn('routine_session_entries.exercise_id', $exerciseIds)
            ->orderByDesc('routine_sessions.fecha')
            ->orderByDesc('routine_session_entries.id')
            ->get(['routine_session_entries.exercise_id', 'routine_session_entries.carga_kg']);

        // La primera de cada ejercicio es la más reciente.
        return $entries->unique('exercise_id')->mapWithKeys(fn (RoutineSessionEntry $entry): array => [$entry->exercise_id => (float) $entry->carga_kg])->all();
    }
}
