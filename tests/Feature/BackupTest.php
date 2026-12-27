<?php

namespace Tests\Feature;

use App\Filament\Widgets\BackupWarning;
use App\Models\User;
use App\Support\BackupStatus;
use Exception;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    /**
     * Configura las copias antes de migrar: el paquete lee su configuración una sola vez, cuando
     * se carga la consola.
     */
    protected function beforeRefreshingDatabase(): void
    {
        // Carpeta propia: los tests no tocan el estado ni los archivos reales.
        File::ensureDirectoryExists(storage_path('framework/testing/backup/source'));
        $this->directory = (string) realpath(storage_path('framework/testing/backup'));

        config([
            'gym.backup_status_path' => $this->directory.'/status.json',
            'backup.backup.name' => 'Backup Prueba',
            'backup.backup.password' => 'una-clave-larga',
            'backup.backup.temporary_directory' => $this->directory.'/temp',
            'backup.backup.source.files.include' => [$this->directory.DIRECTORY_SEPARATOR.'source'],
            'backup.backup.source.files.exclude' => [],
            'backup.backup.source.files.relative_path' => $this->directory,
            'filesystems.disks.google.clientId' => 'id',
            'filesystems.disks.google.clientSecret' => 'secreto',
            'filesystems.disks.google.refreshToken' => 'token',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function at(string $moment, object $event): void
    {
        $this->travelTo($moment);
        event($event);
        $this->travelTo('2026-06-15 10:00');
    }

    private function succeededAt(string $moment): void
    {
        $this->at($moment, new BackupWasSuccessful('google', 'Backup Prueba'));
    }

    private function failedAt(string $moment): void
    {
        $this->at($moment, new BackupHasFailed(new Exception('Sin conexión'), 'google', 'Backup Prueba'));
    }

    /** @return array<string, array{string}> */
    public static function requiredSettings(): array
    {
        return [
            'contraseña' => ['backup.backup.password'],
            'cliente de Google' => ['filesystems.disks.google.clientId'],
            'secreto de Google' => ['filesystems.disks.google.clientSecret'],
            'token de Google' => ['filesystems.disks.google.refreshToken'],
        ];
    }

    #[DataProvider('requiredSettings')]
    public function test_nothing_runs_until_everything_is_configured(string $setting): void
    {
        $this->assertTrue(BackupStatus::isConfigured());

        config([$setting => null]);

        $this->assertFalse(BackupStatus::isConfigured());
        // Fuera de producción no se avisa.
        $this->assertNull(BackupStatus::problem());
        $this->app['env'] = 'production';
        $this->assertStringContainsString('no están configuradas', BackupStatus::problem());
        $this->assertFalse($this->scheduled('backup:run')->filtersPass($this->app));
    }

    public function test_it_warns_until_there_is_a_recent_successful_backup(): void
    {
        $this->assertStringContainsString('Todavía no se hizo ninguna', BackupStatus::problem());

        $this->succeededAt('2026-06-13 02:30');
        $this->assertStringContainsString('es del 13/06/2026 02:30', BackupStatus::problem());

        $this->succeededAt('2026-06-14 02:30');
        $this->assertNull(BackupStatus::problem());

        $this->failedAt('2026-06-15 02:30');
        $this->assertStringContainsString('falló el 15/06/2026 02:30', BackupStatus::problem());

        $this->succeededAt('2026-06-15 09:00');
        $this->assertNull(BackupStatus::problem());
    }

    public function test_only_admins_see_the_warning(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertFalse(BackupWarning::canView());

        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(BackupWarning::canView());
        $this->get('/admin')->assertOk()->assertSee('Todavía no se hizo ninguna copia de seguridad');

        $this->succeededAt('2026-06-15 02:30');
        $this->assertFalse(BackupWarning::canView());
    }

    public function test_the_nightly_tasks_only_run_in_production_and_create_the_folder(): void
    {
        foreach (['backup:clean' => '0 2 * * *', 'backup:run' => '30 2 * * *'] as $command => $expression) {
            Storage::fake('google');
            $event = $this->scheduled($command);

            $this->assertSame($expression, $event->expression);
            $this->assertSame(['production'], $event->environments);

            $event->callBeforeCallbacks($this->app);
            $this->assertTrue(Storage::disk('google')->directoryExists('Backup Prueba'));
        }
    }

    public function test_a_folder_that_cannot_be_created_does_not_stop_the_task(): void
    {
        Storage::shouldReceive('disk')->with('google')->once()->andThrow(new RuntimeException('Sin conexión'));

        BackupStatus::ensureFolders();
    }

    public function test_it_uploads_an_encrypted_zip_and_records_the_result(): void
    {
        Storage::fake('google');
        file_put_contents($this->directory.'/source/foto.jpg', 'FOTO');

        $this->artisan('backup:run', ['--only-files' => true])->assertSuccessful();

        $files = Storage::disk('google')->allFiles('Backup Prueba');
        $this->assertCount(1, $files);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('google')->path($files[0])));
        // En Windows la ruta va con barras invertidas.
        $names = array_map(fn (int $index): string => ltrim(strtr((string) $zip->getNameIndex($index), '\\', '/'), '/'), range(0, $zip->numFiles - 1));
        $index = array_search('source/foto.jpg', $names, true);
        $this->assertIsInt($index, implode(', ', $names));
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex($index)['encryption_method']);
        // Sin la contraseña no se lee; con ella, sí.
        $this->assertFalse(@$zip->getFromIndex($index));
        $zip->setPassword('una-clave-larga');
        $this->assertSame('FOTO', $zip->getFromIndex($index));
        $zip->close();

        $this->assertNull(BackupStatus::problem());
    }

    private function scheduled(string $command): Event
    {
        return collect(app(Schedule::class)->events())
            ->sole(fn (Event $event): bool => str_ends_with((string) $event->command, $command));
    }
}
