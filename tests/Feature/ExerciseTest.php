<?php

namespace Tests\Feature;

use App\Enums\MuscleGroupEnum;
use App\Filament\Resources\Exercises\ExerciseResource;
use App\Filament\Resources\Exercises\Pages\ManageExercises;
use App\Models\Exercise;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ExerciseSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ORI-13: catálogo de ejercicios.
 */
class ExerciseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function youtubeLinks(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            'watch con más datos' => ['https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=30s'],
            'corto' => ['https://youtu.be/dQw4w9WgXcQ?si=abc'],
            'shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ'],
            'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ'],
            'celular sin https' => ['m.youtube.com/watch?v=dQw4w9WgXcQ'],
        ];
    }

    #[DataProvider('youtubeLinks')]
    public function test_any_youtube_link_is_saved_in_a_single_form(string $link): void
    {
        $exercise = Exercise::factory()->create(['video_url' => " {$link} "]);

        $this->assertSame('dQw4w9WgXcQ', Exercise::youtubeId($link));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $exercise->video_url);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $exercise->videoEmbedUrl());
    }

    public function test_other_links_are_not_youtube_videos_and_an_empty_link_is_null(): void
    {
        foreach (['https://vimeo.com/123', 'https://www.youtube.com/channel/abc', 'https://youtu.be/corto', 'hola'] as $link) {
            $this->assertNull(Exercise::youtubeId($link), $link);
        }

        $exercise = Exercise::factory()->create(['video_url' => '  ', 'nombre' => '  Remo   con  barra ']);

        $this->assertNull($exercise->video_url);
        $this->assertNull($exercise->videoEmbedUrl());
        $this->assertSame('Remo con barra', $exercise->nombre);
    }

    public function test_a_profe_creates_an_exercise_with_its_video(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageExercises::class)
            ->callAction(CreateAction::class, [
                'nombre' => 'Sentadilla búlgara',
                'grupo_muscular' => MuscleGroupEnum::Piernas->value,
                'indicaciones' => 'Pie de atrás sobre el banco.',
                'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
            ])
            ->assertHasNoFormErrors();

        $exercise = Exercise::query()->sole();
        $this->assertSame('Sentadilla búlgara', $exercise->nombre);
        $this->assertSame(MuscleGroupEnum::Piernas, $exercise->grupo_muscular);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $exercise->video_url);
    }

    public function test_the_form_requires_a_name_and_group_and_rejects_repeated_names_and_other_links(): void
    {
        $this->actingAs(User::factory()->create());
        Exercise::factory()->create(['nombre' => 'Plancha'])->delete();

        Livewire::test(ManageExercises::class)
            ->callAction(CreateAction::class, ['nombre' => '', 'grupo_muscular' => null])
            ->assertHasFormErrors(['nombre' => 'required', 'grupo_muscular' => 'required']);

        Livewire::test(ManageExercises::class)
            ->callAction(CreateAction::class, [
                'nombre' => 'Plancha',
                'grupo_muscular' => MuscleGroupEnum::Abdominales->value,
                'video_url' => 'https://vimeo.com/123',
            ])
            ->assertHasFormErrors(['nombre' => 'unique', 'video_url']);

        $this->assertSame(1, Exercise::withTrashed()->count());
    }

    public function test_the_list_searches_by_name_and_filters_by_muscle_group(): void
    {
        $this->actingAs(User::factory()->create());
        $squat = Exercise::factory()->create(['nombre' => 'Sentadilla', 'grupo_muscular' => MuscleGroupEnum::Piernas]);
        $bench = Exercise::factory()->create(['nombre' => 'Press de banca', 'grupo_muscular' => MuscleGroupEnum::Pecho]);

        Livewire::test(ManageExercises::class)
            ->assertCanSeeTableRecords([$squat, $bench])
            ->searchTable('senta')
            ->assertCanSeeTableRecords([$squat])
            ->assertCanNotSeeTableRecords([$bench]);

        Livewire::test(ManageExercises::class)
            ->filterTable('grupo_muscular', MuscleGroupEnum::Pecho->value)
            ->assertCanSeeTableRecords([$bench])
            ->assertCanNotSeeTableRecords([$squat]);
    }

    public function test_a_profe_edits_deactivates_and_restores_but_never_deletes_for_good(): void
    {
        $profe = User::factory()->create();
        $this->actingAs($profe);
        $exercise = Exercise::factory()->create(['nombre' => 'Curl']);

        Livewire::test(ManageExercises::class)
            ->callAction(TestAction::make(EditAction::class)->table($exercise), ['nombre' => 'Curl martillo'])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make(DeleteAction::class)->table($exercise));

        $this->assertSoftDeleted($exercise);
        $this->assertSame('Curl martillo', $exercise->fresh()->nombre);
        $this->assertFalse(Exercise::query()->whereKey($exercise->id)->exists());
        $this->assertFalse($profe->can('forceDelete', $exercise));

        Livewire::test(ManageExercises::class)
            ->filterTable('trashed', true)
            ->assertCanSeeTableRecords([$exercise])
            ->callAction(TestAction::make(RestoreAction::class)->table($exercise));

        $this->assertNotSoftDeleted($exercise);
    }

    public function test_the_screen_lives_in_the_routines_group_for_all_the_staff(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(ExerciseResource::getUrl())
            ->assertOk()
            ->assertSee('Rutinas')
            ->assertSee('Ejercicios');

        $this->assertSame('/admin/rutinas/ejercicios', parse_url(ExerciseResource::getUrl(), PHP_URL_PATH));
    }

    public function test_the_base_catalog_loads_once_and_keeps_the_changes_made_from_the_panel(): void
    {
        $this->seed(ExerciseSeeder::class);
        $count = Exercise::query()->count();
        $this->assertGreaterThanOrEqual(30, $count);

        Exercise::query()->where('nombre', 'Sentadilla')->update(['indicaciones' => 'A nuestra manera.']);
        Exercise::query()->where('nombre', 'Plancha')->first()->delete();

        $this->seed(ExerciseSeeder::class);

        $this->assertSame($count, Exercise::withTrashed()->count());
        $this->assertSame('A nuestra manera.', Exercise::query()->where('nombre', 'Sentadilla')->value('indicaciones'));
        $this->assertSoftDeleted(Exercise::withTrashed()->where('nombre', 'Plancha')->first());
    }

    public function test_the_main_seeder_loads_the_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertGreaterThan(0, Exercise::query()->count());
    }
}
