<?php

namespace Tests\Feature;

use App\Enums\ClientStatusEnum;
use App\Filament\Resources\Clients\Actions\BirthdayGreetingAction;
use App\Filament\Widgets\TodayBirthdays;
use App\Models\Client;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ORI-17: cumpleaños del día en el Escritorio.
 */
class TodayBirthdaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-05 21:30');
        $this->actingAs(User::factory()->create());
    }

    private function born(?string $date, array $attributes = []): Client
    {
        return Client::factory()->entrenando()->create(['fecha_nacimiento' => $date, ...$attributes]);
    }

    /** @return list<int> */
    private function today(): array
    {
        return Client::query()->birthdayToday()->orderBy('id')->pluck('id')->all();
    }

    public function test_it_lists_who_turns_years_today_and_only_them(): void
    {
        $birthday = $this->born('1990-03-05');
        $paused = $this->born('2000-03-05', ['estado' => ClientStatusEnum::EnPausa]);
        // Otro día, otro mes, sin fecha, inactivo y dado de baja.
        $this->born('1990-03-06');
        $this->born('1990-05-03');
        $this->born(null);
        $this->born('1990-03-05', ['estado' => ClientStatusEnum::Inactivo]);
        $this->born('1990-03-05')->delete();

        $this->assertSame([$birthday->id, $paused->id], $this->today());
        Livewire::test(TodayBirthdays::class)
            ->assertCanSeeTableRecords([$birthday, $paused])
            ->assertCountTableRecords(2)
            ->assertSee('37 años');
    }

    public function test_it_takes_no_room_when_nobody_turns_years(): void
    {
        $this->born(null);
        $this->get('/admin')->assertOk()->assertDontSeeLivewire(TodayBirthdays::class);

        $this->born('1990-03-05');
        $this->get('/admin')->assertOk()->assertSeeLivewire(TodayBirthdays::class);
    }

    public function test_those_born_on_february_29_are_greeted_on_the_28_when_it_is_not_a_leap_year(): void
    {
        $leap = $this->born('1996-02-29');
        $regular = $this->born('1996-02-28');

        $this->travelTo('2027-02-28 10:00');
        $this->assertSame([$leap->id, $regular->id], $this->today());
        $this->travelTo('2027-03-01 10:00');
        $this->assertSame([], $this->today());
        // Año bisiesto: cada uno en su día.
        $this->travelTo('2028-02-28 10:00');
        $this->assertSame([$regular->id], $this->today());
        $this->travelTo('2028-02-29 10:00');
        $this->assertSame([$leap->id], $this->today());
    }

    public function test_the_greeting_needs_the_news_consent_and_a_valid_phone(): void
    {
        $yes = $this->born('1990-03-05', ['nombre' => 'Ana', 'cel' => '2804123456', 'acepta_novedades' => true]);
        $onlyNotices = $this->born('1990-03-05', ['cel' => '2804123457', 'acepta_avisos_whatsapp' => true, 'acepta_novedades' => false]);
        $noPhone = $this->born('1990-03-05', ['cel' => null, 'acepta_novedades' => true]);

        Livewire::test(TodayBirthdays::class)
            ->assertActionVisible(TestAction::make(BirthdayGreetingAction::class)->table($yes))
            ->assertActionHidden(TestAction::make(BirthdayGreetingAction::class)->table($onlyNotices))
            ->assertActionHidden(TestAction::make(BirthdayGreetingAction::class)->table($noPhone));

        $this->assertStringStartsWith('https://wa.me/5492804123456?text=', $yes->fresh()->birthdayGreetingUrl());
        $this->assertStringContainsString('¡Feliz cumpleaños, Ana!', rawurldecode($yes->fresh()->birthdayGreetingUrl()));
        $this->assertNull($onlyNotices->fresh()->birthdayGreetingUrl());
    }
}
