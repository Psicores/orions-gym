<?php

namespace Tests\Feature;

use App\Filament\Pages\UserManual;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Routine;
use App\Models\RoutineSession;
use App\Models\User;
use App\Services\Routines\LoadProgress;
use Database\Seeders\DemoClientSeeder;
use Database\Seeders\DemoRoutineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ORI-13: cierre (manual y datos de ejemplo).
 */
class RoutineModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manual_explains_routines(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(UserManual::getUrl())
            ->assertOk()
            ->assertSee('id="rutinas"', escape: false)
            ->assertSee('href="#rutinas"', escape: false)
            ->assertSee('Rutinas → Rutinas y plantillas, Ejercicios')
            ->assertSee('Marcar día como hecho');
    }

    public function test_the_demo_members_have_weeks_of_progress_with_different_curves_and_load_once(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seed(DemoClientSeeder::class);

        $this->seed(DemoRoutineSeeder::class);
        $sessions = RoutineSession::query()->count();
        $this->seed(DemoRoutineSeeder::class);

        $this->assertEqualsCanonicalizing(array_keys(DemoRoutineSeeder::TEMPLATES), Routine::query()->templates()->pluck('nombre')->all());
        $this->assertSame(0, Routine::query()->templates()->whereDoesntHave('lines')->count());
        $this->assertSame($admin->id, Routine::query()->active()->value('creada_por_user_id'));
        $this->assertSame($sessions, RoutineSession::query()->count(), 'Correrlo de nuevo no agrega nada.');
        $this->assertSame($sessions, Attendance::query()->count(), 'Un ingreso por cada día hecho.');

        // Sentadilla de cada socio, de la más vieja a la más nueva.
        $squat = [];
        foreach (DemoRoutineSeeder::PROGRESS as $dni => [, , $weeks]) {
            $client = Client::query()->where('dni', $dni)->sole();
            $routine = $client->routines()->sole();
            $dates = $client->routineSessions()->orderBy('fecha')->pluck('fecha');

            $this->assertSame(count(array_filter($weeks, is_int(...))) * $routine->days()->count(), $dates->count());
            $this->assertTrue($routine->fecha_inicio->isSameDay($dates->first()));
            $this->assertTrue($dates->last()->isBefore(today()));
            $this->assertFalse($dates->contains(fn ($date): bool => $date->isSunday()));

            $squat[$dni] = array_column(collect(LoadProgress::forClient($client))->firstWhere('exercise.nombre', 'Sentadilla')['points'], 1);
        }

        // Sube, se estanca, baja y recién empieza.
        $this->assertSame([20.0, 40.0], [$squat['30100001'][0], end($squat['30100001'])]);
        $this->assertGreaterThanOrEqual(4, array_count_values(array_map(strval(...), $squat['30100002']))['45']);
        $this->assertLessThan($squat['30100005'][0], end($squat['30100005']));
        $this->assertCount(3, $squat['30100010']);
        // El que dejó de venir no tiene rutina activa, pero conserva su progreso.
        $this->assertNull(Client::query()->where('dni', '30100005')->sole()->activeRoutine);
        $this->assertSame(5, Routine::query()->active()->count());
    }

    public function test_removing_the_demo_data_takes_the_demo_routines_and_keeps_the_real_ones(): void
    {
        // demo:remove borra los banners de ejemplo: con el disco de prueba no toca los del sitio local.
        Storage::fake('public');
        User::factory()->admin()->create();
        $this->seed(DemoClientSeeder::class);
        $this->seed(DemoRoutineSeeder::class);
        $real = Routine::factory()->withDays(1, 1)->create(['nombre' => 'La del gimnasio']);
        $realClient = Client::factory()->create();
        $real->assignTo($realClient, User::query()->first());

        $this->artisan('demo:remove', ['--force' => true])->assertSuccessful();

        $this->assertSame(['La del gimnasio'], Routine::withTrashed()->templates()->pluck('nombre')->all());
        $this->assertSame(1, Routine::withTrashed()->ofClients()->count());
        $this->assertTrue($realClient->fresh()->activeRoutine->exists);
        $this->assertSame(0, RoutineSession::query()->count());
    }
}
