<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Livewire\MemberRoutine;
use App\Models\Client;
use App\Models\Routine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ORI-13: "Mi rutina" en el portal del socio.
 */
class MemberRoutineTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_a_routine_the_member_is_sent_to_ask_for_one(): void
    {
        $this->actingAs(Client::factory()->create(), 'client')
            ->get(route('member.routine'))
            ->assertOk()
            ->assertSee('Todavía no tenés una rutina.')
            ->assertSee('Pedísela a un profe en recepción');
    }

    public function test_the_member_sees_only_their_active_routine_starting_on_the_first_day(): void
    {
        $client = Client::factory()->create();
        $routine = Routine::factory()->forClient($client)->withDays(2, 1)->create(['nombre' => 'Fuerza 2 días', 'objetivo' => 'Fuerza', 'notas' => 'Entrada en calor 10 min']);
        Routine::factory()->forClient($client)->create(['nombre' => 'La vieja', 'fecha_fin' => today()->subDay()]);
        Routine::factory()->forClient()->create(['nombre' => 'La de otro']);
        $firstDay = $routine->days()->first();
        $line = $firstDay->lines()->first();
        $line->update(['series' => 4, 'repeticiones' => '8-10', 'descanso' => '90 s', 'carga' => '30 kg', 'nota' => 'Bajar lento']);
        $line->exercise->update(['indicaciones' => 'Espalda recta.']);
        $secondDayExercise = $routine->days()->get()[1]->lines()->first()->exercise;

        $this->actingAs($client, 'client')
            ->get(route('member.routine'))
            ->assertOk()
            ->assertSee(['Fuerza 2 días', 'Objetivo: Fuerza', 'Entrada en calor 10 min', 'Día A', 'Día B'])
            ->assertSee([$line->exercise->nombre, '4 × 8-10', '90 s', '30 kg', 'Bajar lento', 'Espalda recta.'])
            ->assertDontSee($secondDayExercise->nombre)
            ->assertDontSee('La vieja')
            ->assertDontSee('La de otro');
    }

    public function test_choosing_a_day_shows_its_exercises_and_a_foreign_day_falls_back_to_the_first(): void
    {
        $client = Client::factory()->create();
        $routine = Routine::factory()->forClient($client)->withDays(2, 1)->create();
        [$dayA, $dayB] = $routine->days()->with('lines.exercise')->get()->all();
        $foreign = Routine::factory()->forClient()->withDays(1, 1)->create()->days()->first();

        Livewire::actingAs($client, 'client')
            ->test(MemberRoutine::class)
            ->assertSee($dayA->lines[0]->exercise->nombre)
            ->call('selectDay', $dayB->id)
            ->assertSee($dayB->lines[0]->exercise->nombre)
            ->assertDontSee($dayA->lines[0]->exercise->nombre)
            ->set('day', $foreign->id)
            ->assertSee($dayA->lines[0]->exercise->nombre)
            ->assertDontSee($foreign->lines()->first()->exercise->nombre);
    }

    public function test_a_deactivated_exercise_still_shows_and_the_video_loads_without_cookies_only_on_demand(): void
    {
        $client = Client::factory()->create();
        $routine = Routine::factory()->forClient($client)->withDays(1, 1)->create();
        $exercise = $routine->lines()->first()->exercise;
        $exercise->update(['video_url' => 'https://youtu.be/dQw4w9WgXcQ']);
        $exercise->delete();

        $response = $this->actingAs($client, 'client')->get(route('member.routine'))->assertOk()->assertSee($exercise->nombre)->assertSee('Ver video');

        $this->assertMatchesRegularExpression('#<template x-if="video">\s*<iframe\s+src="https://www\.youtube-nocookie\.com/embed/dQw4w9WgXcQ#', $response->getContent());
        $this->assertStringContainsString('https://www.youtube-nocookie.com', SecurityHeaders::REPORT_ONLY_POLICY['frame-src']);
    }

    public function test_the_bottom_navigation_has_routine_and_account_keeping_the_scan_button_in_the_middle(): void
    {
        $html = $this->actingAs(Client::factory()->create(), 'client')
            ->get(route('member.routine'))
            ->assertOk()
            ->getContent();

        preg_match('/<nav.*?<\/nav>/s', $html, $nav);
        preg_match_all('/<span>([^<]+)<\/span>/', $nav[0], $labels);
        $this->assertSame(['Inicio', 'Rutina', 'Escanear QR', 'Historial', 'Cuenta'], array_map('trim', $labels[1]));
        $this->assertStringContainsString('grid-cols-5', $nav[0]);
        $this->assertSame(1, preg_match('/href="'.preg_quote(route('member.routine'), '/').'"[^>]*aria-current="page"/s', $nav[0]));
    }
}
