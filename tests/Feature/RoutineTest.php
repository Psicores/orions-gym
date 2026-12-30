<?php

namespace Tests\Feature;

use App\Enums\MuscleGroupEnum;
use App\Filament\Resources\Routines\Pages\CreateRoutine;
use App\Filament\Resources\Routines\Pages\EditRoutine;
use App\Filament\Resources\Routines\Pages\ListRoutines;
use App\Filament\Resources\Routines\RoutineResource;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/**
 * ORI-13: rutinas y plantillas en el panel.
 */
class RoutineTest extends TestCase
{
    use RefreshDatabase;

    /** Nombres de los días y de los ejercicios de una rutina, en orden. */
    private function outline(Routine $routine): array
    {
        return $routine->days()->with('lines.exercise')->get()
            ->mapWithKeys(fn ($day): array => [$day->nombre => $day->lines->map(fn ($line): string => "{$line->exercise->nombre} {$line->series}x{$line->repeticiones}")->all()])
            ->all();
    }

    public function test_assigning_a_template_copies_it_whole_and_archives_the_previous_routine(): void
    {
        $profe = User::factory()->create();
        $client = Client::factory()->create();
        $previous = Routine::factory()->forClient($client)->create(['fecha_inicio' => today()->subMonth()]);
        $template = Routine::factory()->withDays(3, 2)->create(['nombre' => 'Principiante 3 días', 'notas' => 'Entrada en calor 10 min']);

        $copy = $template->assignTo($client, $profe);

        $this->assertFalse($copy->es_plantilla);
        $this->assertSame($client->id, $copy->client_id);
        $this->assertSame($template->id, $copy->template_id);
        $this->assertSame($profe->id, $copy->creada_por_user_id);
        $this->assertTrue($copy->fecha_inicio->isToday());
        $this->assertTrue($copy->isActive());
        $this->assertSame('Entrada en calor 10 min', $copy->notas);
        $this->assertSame($this->outline($template), $this->outline($copy));
        $this->assertSame(['Día A', 'Día B', 'Día C'], array_keys($this->outline($copy)));

        $this->assertTrue($previous->fresh()->fecha_fin->isToday());
        $this->assertTrue($client->activeRoutine->is($copy));
        $this->assertSame([$copy->id, $previous->id], $client->routines()->pluck('id')->all());

        // Ajustar la copia no toca la plantilla.
        $copy->days()->first()->lines()->first()->update(['series' => 5]);
        $this->assertSame(3, $template->days()->first()->lines()->first()->series);
        $this->assertTrue($template->fresh()->es_plantilla);
        $this->assertSame(6, $template->lines()->count());
    }

    public function test_a_copy_of_a_members_routine_keeps_the_original_template(): void
    {
        $template = Routine::factory()->withDays(1, 1)->create();
        $first = $template->assignTo(Client::factory()->create(), User::factory()->create());

        $second = $first->assignTo(Client::factory()->create(), User::factory()->create());

        $this->assertSame($template->id, $second->template_id);
        $this->assertTrue($first->fresh()->isActive());
    }

    public function test_duplicating_makes_another_template_and_only_templates_can_be_duplicated(): void
    {
        $profe = User::factory()->create();
        $template = Routine::factory()->withDays(2, 3)->create(['nombre' => 'Fuerza']);

        $copy = $template->duplicate($profe);

        $this->assertTrue($copy->es_plantilla);
        $this->assertSame('Fuerza (copia)', $copy->nombre);
        $this->assertSame($this->outline($template), $this->outline($copy));
        $this->assertSame(2, Routine::query()->templates()->count());

        $this->expectException(LogicException::class);
        Routine::factory()->forClient()->create()->duplicate($profe);
    }

    public function test_the_exercise_list_hides_deactivated_ones_unless_already_chosen(): void
    {
        $squat = Exercise::factory()->create(['nombre' => 'Sentadilla', 'grupo_muscular' => MuscleGroupEnum::Piernas]);
        $bench = Exercise::factory()->create(['nombre' => 'Press de banca', 'grupo_muscular' => MuscleGroupEnum::Pecho]);
        $old = Exercise::factory()->create(['nombre' => 'Máquina vieja', 'grupo_muscular' => MuscleGroupEnum::Piernas]);
        $old->delete();

        $this->assertSame(
            ['Piernas' => [$squat->id => 'Sentadilla'], 'Pecho' => [$bench->id => 'Press de banca']],
            RoutineResource::exerciseOptions(),
        );
        $this->assertSame('Máquina vieja (dado de baja)', RoutineResource::exerciseOptions($old->id)['Piernas'][$old->id]);
    }

    public function test_a_profe_builds_a_three_day_template_and_assigns_it_to_a_member(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $profe = User::factory()->create();
        $this->actingAs($profe);
        [$squat, $bench, $row] = [Exercise::factory()->create(), Exercise::factory()->create(), Exercise::factory()->create()];

        Livewire::test(CreateRoutine::class)
            ->fillForm([
                'nombre' => 'Principiante 3 días',
                'objetivo' => 'Fuerza',
                'days' => [
                    ['nombre' => 'Día A · Piernas', 'lines' => [
                        ['exercise_id' => $squat->id, 'series' => 4, 'repeticiones' => '10-12', 'descanso' => '90 s', 'carga' => '20 kg', 'nota' => null],
                    ]],
                    ['nombre' => 'Día B · Pecho', 'lines' => [
                        ['exercise_id' => $bench->id, 'series' => 3, 'repeticiones' => '8', 'descanso' => null, 'carga' => null, 'nota' => 'Bajar lento'],
                    ]],
                    ['nombre' => 'Día C · Espalda', 'lines' => [
                        ['exercise_id' => $row->id, 'series' => 3, 'repeticiones' => '12', 'descanso' => null, 'carga' => null, 'nota' => null],
                        ['exercise_id' => $squat->id, 'series' => 2, 'repeticiones' => '30 s', 'descanso' => null, 'carga' => null, 'nota' => null],
                    ]],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $template = Routine::query()->sole();
        $this->assertTrue($template->es_plantilla);
        $this->assertNull($template->client_id);
        $this->assertSame($profe->id, $template->creada_por_user_id);
        $this->assertSame(['Día A · Piernas', 'Día B · Pecho', 'Día C · Espalda'], array_keys($this->outline($template)));
        $this->assertSame(["{$row->nombre} 3x12", "{$squat->nombre} 2x30 s"], $this->outline($template)['Día C · Espalda']);

        $client = Client::factory()->create();
        Livewire::test(ListRoutines::class)
            ->callAction(TestAction::make('assign')->table($template), ['client_id' => $client->id])
            ->assertHasNoFormErrors();

        $copy = $client->fresh()->activeRoutine;
        $this->assertNotNull($copy);
        $this->assertSame($this->outline($template), $this->outline($copy));
    }

    public function test_a_routine_needs_a_name_a_day_and_an_exercise_per_line(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateRoutine::class)
            ->fillForm(['nombre' => '', 'days' => []])
            ->call('create')
            ->assertHasFormErrors(['nombre' => 'required', 'days' => 'min']);

        Livewire::test(CreateRoutine::class)
            ->fillForm(['nombre' => 'X', 'days' => [['nombre' => '', 'lines' => [['exercise_id' => null]]]]])
            ->call('create')
            ->assertHasFormErrors(['days.0.nombre' => 'required', 'days.0.lines.0.exercise_id' => 'required']);

        $undoRepeaterFake();
        $this->assertSame(0, Routine::withTrashed()->count());
    }

    public function test_editing_a_members_routine_keeps_a_deactivated_exercise_and_saves_the_new_order(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create(['nombre' => 'Ana', 'apellido' => 'Gómez']);
        $routine = Routine::factory()->forClient($client)->withDays(2, 1)->create();
        $old = $routine->lines()->first()->exercise;
        $old->delete();
        $new = Exercise::factory()->create();

        Livewire::test(EditRoutine::class, ['record' => $routine->getRouteKey()])
            ->assertSee('Rutina de Ana Gómez')
            ->fillForm([
                'nombre' => 'Ajustada',
                'days' => [
                    ['nombre' => 'Día B', 'lines' => [['exercise_id' => $new->id, 'series' => 2, 'repeticiones' => '15']]],
                    ['nombre' => 'Día A', 'lines' => [['exercise_id' => $old->id, 'series' => 3, 'repeticiones' => '10-12']]],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();
        $routine->refresh();
        $this->assertSame('Ajustada', $routine->nombre);
        $this->assertSame(['Día B', 'Día A'], array_keys($this->outline($routine)));
        $this->assertSame($old->id, $routine->days()->get()[1]->lines()->first()->exercise_id);
    }

    public function test_the_tabs_split_templates_and_members_routines(): void
    {
        $this->actingAs(User::factory()->create());
        $template = Routine::factory()->create();
        $active = Routine::factory()->forClient()->create();
        $archived = Routine::factory()->forClient()->create(['fecha_fin' => today()]);

        Livewire::test(ListRoutines::class)
            ->assertCanSeeTableRecords([$template])
            ->assertCanNotSeeTableRecords([$active, $archived])
            ->set('activeTab', 'socios')
            ->assertCanSeeTableRecords([$active, $archived])
            ->assertCanNotSeeTableRecords([$template])
            ->assertSee('Activa')
            ->assertSee('Hasta '.today()->format('d/m/Y'));
    }

    public function test_duplicating_from_the_list_opens_the_copy(): void
    {
        $this->actingAs(User::factory()->create());
        $template = Routine::factory()->withDays(1, 1)->create(['nombre' => 'Base']);

        Livewire::test(ListRoutines::class)
            ->callAction(TestAction::make('duplicate')->table($template))
            ->assertRedirect(EditRoutine::getUrl(['record' => Routine::query()->where('nombre', 'Base (copia)')->sole()]));
    }

    public function test_only_an_admin_deactivates_templates_and_nobody_deletes_them_for_good(): void
    {
        $template = Routine::factory()->create();
        $profe = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($profe);
        Livewire::test(ListRoutines::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($template));

        $this->actingAs($admin);
        Livewire::test(ListRoutines::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($template));

        $this->assertSoftDeleted($template);
        $this->assertFalse($admin->can('forceDelete', $template));
        $this->actingAs($admin)->get(RoutineResource::getUrl('edit', ['record' => $template]))->assertOk();
    }

    public function test_the_screens_load_for_the_staff_in_the_routines_group(): void
    {
        $this->actingAs(User::factory()->create());
        $routine = Routine::factory()->withDays()->create();

        $this->get(RoutineResource::getUrl())->assertOk()->assertSee('Rutinas y plantillas')->assertSee('Nueva plantilla');
        $this->get(RoutineResource::getUrl('create'))->assertOk();
        $this->get(RoutineResource::getUrl('edit', ['record' => $routine]))->assertOk()->assertSee('Plantilla: '.$routine->nombre);
        $this->assertSame('/admin/rutinas', parse_url(RoutineResource::getUrl(), PHP_URL_PATH));
    }
}
