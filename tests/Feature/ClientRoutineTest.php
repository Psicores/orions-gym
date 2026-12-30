<?php

namespace Tests\Feature;

use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Clients\RelationManagers\ClientRoutinesRelationManager;
use App\Filament\Resources\Routines\Pages\EditRoutine;
use App\Models\Client;
use App\Models\Routine;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ORI-13: rutina en la ficha del cliente.
 */
class ClientRoutineTest extends TestCase
{
    use RefreshDatabase;

    /** La pestaña Rutina de la ficha de $client. */
    private function tab(Client $client)
    {
        return Livewire::test(ClientRoutinesRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewClient::class]);
    }

    public function test_a_blank_routine_archives_the_previous_one_and_starts_with_day_a(): void
    {
        $client = Client::factory()->create();
        $previous = Routine::factory()->forClient($client)->create();

        $routine = Routine::startBlankFor($client, User::factory()->create(), '  Rutina de Ana  ');

        $this->assertSame('Rutina de Ana', $routine->nombre);
        $this->assertNull($routine->template_id);
        $this->assertTrue($routine->isActive());
        $this->assertSame(['Día A'], $routine->days()->pluck('nombre')->all());
        $this->assertTrue($previous->fresh()->fecha_fin->isToday());
    }

    public function test_the_active_routine_is_found_even_when_a_newer_one_is_already_archived(): void
    {
        $client = Client::factory()->create();
        $active = Routine::factory()->forClient($client)->create();
        Routine::factory()->forClient($client)->create(['fecha_fin' => today()]);
        Routine::factory()->create(['client_id' => null]);

        $this->assertTrue($client->activeRoutine->is($active));
    }

    public function test_finishing_leaves_the_member_without_an_active_routine_and_keeps_old_dates(): void
    {
        $client = Client::factory()->create();
        $old = Routine::factory()->forClient($client)->create(['fecha_fin' => today()->subMonth()]);
        $active = Routine::factory()->forClient($client)->create();

        $active->finish();
        $old->finish();

        $this->assertTrue($active->fresh()->fecha_fin->isToday());
        $this->assertTrue($old->fresh()->fecha_fin->isSameDay(today()->subMonth()));
        $this->assertNull($client->fresh()->activeRoutine);
    }

    public function test_the_card_lists_the_active_routine_first_and_then_the_history(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();
        $other = Routine::factory()->forClient()->create();
        $old = Routine::factory()->forClient($client)->create(['fecha_inicio' => today()->subMonths(2), 'fecha_fin' => today()->subMonth()]);
        $active = Routine::factory()->forClient($client)->create(['fecha_inicio' => today()->subMonths(3)]);

        $this->tab($client)
            ->assertCanSeeTableRecords([$active, $old], inOrder: true)
            ->assertCanNotSeeTableRecords([$other])
            ->assertSee('Activa')
            ->assertSee('Hasta '.today()->subMonth()->format('d/m/Y'));
    }

    public function test_assigning_a_template_from_the_card_stays_on_the_card(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();
        $previous = Routine::factory()->forClient($client)->create(['nombre' => 'La de antes']);
        $template = Routine::factory()->withDays(2, 2)->create();

        $this->tab($client)
            ->mountAction(TestAction::make('assignRoutine')->table())
            ->assertMountedActionModalSee('La rutina actual (La de antes) pasa al historial.')
            ->fillForm(['template_id' => $template->id])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $active = $client->fresh()->activeRoutine;
        $this->assertSame($template->id, $active->template_id);
        $this->assertSame(4, $active->lines()->count());
        $this->assertFalse($previous->fresh()->isActive());
    }

    public function test_a_blank_routine_from_the_card_opens_the_editor(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create(['nombre' => 'Ana']);

        $this->tab($client)
            ->callAction(TestAction::make('assignRoutine')->table(), ['template_id' => null, 'nombre' => 'Rutina de Ana'])
            ->assertHasNoFormErrors()
            ->assertRedirect(EditRoutine::getUrl(['record' => $client->fresh()->activeRoutine]));

        $this->assertSame('Rutina de Ana', $client->fresh()->activeRoutine->nombre);
    }

    public function test_the_card_shows_the_whole_routine_and_finishes_the_active_one(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();
        $routine = Routine::factory()->forClient($client)->withDays(2, 1)->create(['objetivo' => 'Fuerza']);
        $line = $routine->lines()->first();
        $line->update(['carga' => '20 kg', 'nota' => 'Bajar lento']);
        $line->exercise->delete();

        $this->tab($client)
            ->mountAction(TestAction::make('view')->table($routine))
            ->assertMountedActionModalSee(['Fuerza', 'Día A', 'Día B', $line->exercise->nombre, '(dado de baja)', '3 × 10-12 · descanso 60 s · 20 kg', 'Bajar lento']);

        $this->tab($client)
            ->callAction(TestAction::make('finish')->table($routine));

        $this->assertFalse($routine->fresh()->isActive());
    }

    public function test_the_card_has_the_routine_tab(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();

        $this->assertContains(ClientRoutinesRelationManager::class, ClientResource::getRelations());
        $this->get(ClientResource::getUrl('view', ['record' => $client]))->assertOk()->assertSee('Rutina');
    }
}
