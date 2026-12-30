<?php

namespace Tests\Feature;

use App\Support\CronSignal;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ORI-18: /up/full para el monitoreo externo.
 */
class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        // Hora fija, para probar el límite justo.
        $this->travelTo('2027-01-10 10:00:00');
        // Señal en una carpeta propia, para no tocar la de la aplicación.
        $this->folder = sys_get_temp_dir().'/salud-'.uniqid();
        File::ensureDirectoryExists($this->folder.'/framework');
        config(['gym.cron_signal_path' => $this->folder.'/cron-signal']);
        $this->artisan('cron:signal')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        chmod($this->folder.'/framework', 0755);
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_everything_fine_answers_200_without_details(): void
    {
        $response = $this->get('/up/full')->assertOk()->assertExactJson(['estado' => 'ok']);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies(), 'No abre una sesión.');
        $this->assertSame([], glob(storage_path('framework/salud-*')), 'El archivo de prueba no queda.');
    }

    public function test_an_old_or_missing_cron_signal_answers_503(): void
    {
        $this->travel(CronSignal::MAX_MINUTES)->minutes();
        $this->get('/up/full')->assertOk();

        $this->travel(1)->minutes();
        $this->get('/up/full')->assertStatus(503)->assertExactJson(['estado' => 'falla']);

        $this->artisan('cron:signal')->assertSuccessful();
        $this->get('/up/full')->assertOk();

        foreach (['', 'cualquier cosa'] as $broken) {
            file_put_contents(config('gym.cron_signal_path'), $broken);
            $this->get('/up/full')->assertStatus(503);
        }

        unlink(config('gym.cron_signal_path'));
        $this->get('/up/full')->assertStatus(503);
    }

    public function test_the_signal_runs_as_a_process_like_the_nightly_tasks(): void
    {
        $events = collect(app(Schedule::class)->events());
        $signal = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'cron:signal'));

        // Con Schedule::call() no tendría comando, y andaría aunque proc_open esté bloqueada.
        $this->assertNotNull($signal);
        $this->assertSame('*/5 * * * *', $signal->expression);
    }

    public function test_a_database_that_does_not_answer_gives_503(): void
    {
        $default = config('database.default');
        config(['database.connections.rota' => ['driver' => 'sqlite', 'database' => '/no/existe/base.sqlite']]);

        try {
            config(['database.default' => 'rota']);
            DB::purge('rota');

            $this->get('/up/full')->assertStatus(503)->assertExactJson(['estado' => 'falla']);
        } finally {
            config(['database.default' => $default]);
        }
    }

    public function test_storage_that_cannot_be_written_gives_503(): void
    {
        chmod($this->folder.'/framework', 0555);
        $original = $this->app->storagePath();

        try {
            $this->app->useStoragePath($this->folder);
            $this->get('/up/full')->assertStatus(503)->assertExactJson(['estado' => 'falla']);
        } finally {
            $this->app->useStoragePath($original);
        }
    }
}
