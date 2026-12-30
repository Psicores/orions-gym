<?php

namespace Tests\Feature;

use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Clients\RelationManagers\ClientRoutinesRelationManager;
use App\Livewire\MemberRoutine;
use App\Models\Client;
use App\Models\Routine;
use App\Models\RoutineSession;
use App\Models\User;
use App\Services\Routines\LoadProgress;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ORI-13: progreso (días hechos y evolución de cargas).
 */
class RoutineProgressTest extends TestCase
{
    use RefreshDatabase;

    /** Socio con una rutina activa de $days días y $lines ejercicios por día. */
    private function memberWithRoutine(int $days = 3, int $lines = 2): array
    {
        $client = Client::factory()->create();
        $routine = Routine::factory()->forClient($client)->withDays($days, $lines)->create();

        return [$client, $routine->load('days.lines.exercise')];
    }

    public function test_recording_a_day_saves_its_loads_and_doing_it_again_today_replaces_them(): void
    {
        [$client, $routine] = $this->memberWithRoutine();
        [$dayA, $dayB] = [$routine->days[0], $routine->days[1]];
        [$first, $second] = $dayA->lines->all();

        $session = RoutineSession::record($client, $dayA, [$first->id => '22,5', $second->id => '', $dayB->lines[0]->id => 50]);

        $this->assertSame('Día A', $session->dia_nombre);
        $this->assertTrue($session->fecha->isToday());
        $this->assertSame(['22.50'], $session->entries->pluck('carga_kg')->all());
        $this->assertSame($first->exercise_id, $session->entries[0]->exercise_id);

        RoutineSession::record($client, $dayA, [$second->id => 30]);

        $this->assertSame(1, RoutineSession::query()->count());
        $this->assertSame([$second->id], $session->fresh()->entries()->pluck('routine_line_id')->all());
    }

    public function test_a_load_that_is_not_a_number_in_range_saves_nothing(): void
    {
        [$client, $routine] = $this->memberWithRoutine();
        $line = $routine->days[0]->lines[0];

        foreach (['mucho', '-5', '1000'] as $wrong) {
            try {
                RoutineSession::record($client, $routine->days[0], [$line->id => $wrong]);
                $this->fail("Aceptó {$wrong}");
            } catch (InvalidArgumentException) {
                $this->assertSame(0, RoutineSession::query()->count());
            }
        }
    }

    public function test_the_next_day_follows_the_last_one_done_and_wraps_around(): void
    {
        [$client, $routine] = $this->memberWithRoutine(3, 1);
        [$dayA, $dayB, $dayC] = $routine->days->all();

        $this->assertTrue($routine->nextDay()->is($dayA));

        $this->travelTo(now()->subDays(2));
        RoutineSession::record($client, $dayA, []);
        $this->travelBack();
        $this->assertTrue($routine->nextDay()->is($dayB));

        $this->travelTo(now()->subDay());
        RoutineSession::record($client, $dayC, []);
        $this->travelBack();
        $this->assertTrue($routine->nextDay()->is($dayA));

        RoutineSession::record($client, $dayB, []);
        $this->assertTrue($routine->nextDay()->is($dayC));

        $dayC->delete();
        $this->assertTrue($routine->fresh()->nextDay()->is($dayA));
    }

    public function test_two_weeks_of_loads_show_the_evolution_of_each_exercise(): void
    {
        [$client, $routine] = $this->memberWithRoutine(1, 2);
        $day = $routine->days[0];
        [$squat, $bench] = $day->lines->all();

        foreach ([14 => 20, 10 => 22.5, 7 => 22.5, 3 => 25, 0 => 27.5] as $daysAgo => $kg) {
            $this->travelTo(now()->subDays($daysAgo));
            RoutineSession::record($client, $day, [$squat->id => $kg, $bench->id => $daysAgo === 0 ? 40 : null]);
            $this->travelBack();
        }
        RoutineSession::record(Client::factory()->create(), $day, [$squat->id => 100]);

        $rows = collect(LoadProgress::forClient($client))->keyBy(fn (array $row): int => $row['exercise']->id);

        $this->assertSame([20.0, 22.5, 22.5, 25.0, 27.5], array_column($rows[$squat->exercise_id]['points'], 1));
        $this->assertTrue($rows[$squat->exercise_id]['points'][0][0]->isSameDay(today()->subDays(14)));
        $this->assertSame(7.5, $rows[$squat->exercise_id]['delta']);
        $this->assertSame([40.0], array_column($rows[$bench->exercise_id]['points'], 1));
        $recent = collect(LoadProgress::forClient($client, today()->subDays(7)->toImmutable()))->keyBy(fn (array $row): int => $row['exercise']->id);
        $this->assertSame([22.5, 25.0, 27.5], array_column($recent[$squat->exercise_id]['points'], 1));

        // y = 2 + (máximo − valor) × 28 / rango: 20 abajo (30), 27,5 arriba (2).
        $this->assertSame('0,30 30,20.7 60,20.7 90,11.3 120,2', LoadProgress::sparkline($rows[$squat->exercise_id]['points']));
        $this->assertSame('60,16', LoadProgress::sparkline([[today(), 5.0]]));
    }

    public function test_the_member_marks_the_day_done_with_loads_and_the_next_visit_opens_the_next_day(): void
    {
        [$client, $routine] = $this->memberWithRoutine(2, 2);
        [$dayA, $dayB] = $routine->days->all();
        $line = $dayA->lines[0];

        Livewire::actingAs($client, 'client')
            ->test(MemberRoutine::class)
            ->assertSee($line->exercise->nombre)
            ->assertSee('Marcar día como hecho')
            ->set("loads.{$line->id}", '25')
            ->call('markDone', $dayA->id)
            ->assertHasNoErrors()
            ->assertSee('¡Día A hecho hoy!')
            ->assertSee('Guardar cambios de las cargas');

        $this->assertSame(['25.00'], $client->routineSessions()->first()->entries()->pluck('carga_kg')->all());

        $this->travelTo(now()->addDay());
        Livewire::actingAs($client, 'client')
            ->test(MemberRoutine::class)
            ->assertSee($dayB->lines[0]->exercise->nombre)
            ->assertDontSee('hecho hoy')
            ->call('selectDay', $dayA->id)
            ->assertSee('La última vez: 25 kg')
            ->assertSet('loads', []);
    }

    public function test_reopening_a_day_done_today_brings_back_its_loads(): void
    {
        [$client, $routine] = $this->memberWithRoutine(2, 1);
        $line = $routine->days[0]->lines[0];
        RoutineSession::record($client, $routine->days[0], [$line->id => '22.5']);

        Livewire::actingAs($client, 'client')
            ->test(MemberRoutine::class, ['day' => $routine->days[0]->id])
            ->assertSet('loads', [$line->id => '22.5'])
            ->assertSee('¡Día A hecho hoy!');
    }

    public function test_a_wrong_load_shows_an_error_and_a_foreign_day_cannot_be_marked(): void
    {
        [$client, $routine] = $this->memberWithRoutine(1, 1);
        $foreignDay = Routine::factory()->forClient()->withDays(1, 1)->create()->days()->first();

        Livewire::actingAs($client, 'client')
            ->test(MemberRoutine::class)
            ->set('loads.'.$routine->days[0]->lines[0]->id, 'mucho')
            ->call('markDone', $routine->days[0]->id)
            ->assertHasErrors('loads')
            ->assertSee('Revisá las cargas')
            ->call('markDone', $foreignDay->id);

        $this->assertSame(0, RoutineSession::query()->count());
    }

    public function test_the_card_shows_the_progress_of_each_exercise(): void
    {
        $this->actingAs(User::factory()->create());
        [$client, $routine] = $this->memberWithRoutine(1, 1);
        $line = $routine->days[0]->lines[0];
        $this->travelTo(now()->subDays(14));
        RoutineSession::record($client, $routine->days[0], [$line->id => 20]);
        $this->travelBack();
        RoutineSession::record($client, $routine->days[0], [$line->id => 27.5]);

        Livewire::test(ClientRoutinesRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewClient::class])
            ->mountAction(TestAction::make('progress')->table())
            ->assertMountedActionModalSeeHtml('<strong>2</strong> días hechos en los últimos 30 días')
            ->assertMountedActionModalSee(['Último: Día A', $line->exercise->nombre, '2 registros', '20 kg', '27,5 kg', '+7,5 kg']);

        Livewire::test(ClientRoutinesRelationManager::class, ['ownerRecord' => Client::factory()->create(), 'pageClass' => ViewClient::class])
            ->mountAction(TestAction::make('progress')->table())
            ->assertMountedActionModalSee('Todavía no anotó cargas');
    }

    public function test_the_member_sees_the_history_of_their_own_loads_even_without_a_routine(): void
    {
        [$client, $routine] = $this->memberWithRoutine(1, 1);
        $line = $routine->days[0]->lines[0];
        foreach ([14 => 20, 7 => 27.5, 0 => 25] as $daysAgo => $kg) {
            $this->travelTo(now()->subDays($daysAgo));
            RoutineSession::record($client, $routine->days[0], [$line->id => $kg]);
            $this->travelBack();
        }
        RoutineSession::record(Client::factory()->create(), $routine->days[0], [$line->id => 100]);
        $routine->update(['fecha_fin' => today()->subDay()]);

        Livewire::actingAs($client, 'client')->test(MemberRoutine::class)->assertDontSee('Tu mejor marca')
            ->set('tab', 'progreso')
            ->assertSee($line->exercise->nombre)->assertSeeInOrder(['(+5 kg', '25 kg', 'Tu mejor marca', '27,5 kg', '20 kg'])->assertDontSee('100 kg');

        Livewire::actingAs(Client::factory()->create(), 'client')->test(MemberRoutine::class)->set('tab', 'progreso')
            ->assertSee('Todavía no anotaste cargas.');
    }
}
