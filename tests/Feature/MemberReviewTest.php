<?php

namespace Tests\Feature;

use App\Enums\ReviewStatusEnum;
use App\Enums\SiteSectionEnum;
use App\Filament\Pages\SiteReviews;
use App\Livewire\MemberDashboard;
use App\Livewire\MemberReviewForm;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\MemberReview;
use App\Models\SiteContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ORI-14: opiniones que los socios dejan desde su portal y el administrador publica.
 */
class MemberReviewTest extends TestCase
{
    use RefreshDatabase;

    private function member(): Client
    {
        return Client::factory()->create(['nombre' => 'Lucía', 'apellido' => 'Fernández']);
    }

    /** @return array<string, mixed> Argumentos de los botones del panel. */
    private function arguments(MemberReview $review): array
    {
        return ['review' => $review->id, 'version' => $review->version()];
    }

    public function test_a_review_is_only_public_after_an_admin_publishes_it(): void
    {
        $client = $this->member();
        SiteContent::query()->create(['section' => SiteSectionEnum::Opiniones, 'data' => ['opiniones' => [['autor' => 'Martín G.', 'texto' => 'Cargada a mano.', 'estrellas' => 5]]]]);

        Livewire::actingAs($client, 'client')->test(MemberReviewForm::class)
            ->assertSee('Lucía F.')
            ->set('estrellas', 4)->set('texto', '  Muy buen ambiente.  ')
            ->call('save')->assertHasNoErrors()->assertSee('¡Gracias por tu opinión!');

        $review = $client->review()->sole();
        $this->assertSame([4, 'Muy buen ambiente.', ReviewStatusEnum::Pendiente], [$review->estrellas, $review->texto, $review->estado]);
        $this->get(route('inicio'))->assertSee('Cargada a mano.')->assertDontSee('Muy buen ambiente.');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'web');
        $this->assertSame('1', SiteReviews::getNavigationBadge());
        Livewire::test(SiteReviews::class)->assertSee(['Para revisar (1)', 'Lucía F.', 'Muy buen ambiente.'])
            ->callAction('publishReview', arguments: $this->arguments($review))->assertNotified('Opinión publicada')
            // El número del menú se actualiza en el momento.
            ->assertDispatched('refresh-sidebar');

        $this->assertNull(SiteReviews::getNavigationBadge());
        $this->assertTrue($admin->is(User::query()->find($review->fresh()->revisada_por_user_id)));
        $this->get(route('inicio'))->assertSeeInOrder(['4 de 5 estrellas', 'Muy buen ambiente.', 'Lucía F.', 'Cargada a mano.'])->assertDontSee('Fernández');

        Livewire::test(SiteReviews::class)->callAction('hideReview', arguments: $this->arguments($review));
        $this->get(route('inicio'))->assertDontSee('Muy buen ambiente.');
    }

    public function test_changing_it_sends_it_back_to_review_and_a_stale_screen_cannot_publish_it(): void
    {
        $client = $this->member();
        $admin = User::factory()->admin()->create();
        $review = MemberReview::submit($client, 5, 'Excelente.');
        $read = $this->arguments($review);
        $this->assertTrue($review->review(ReviewStatusEnum::Publicada, $admin, $review->version()));

        // Guardarla igual no la saca del sitio.
        $this->assertSame(ReviewStatusEnum::Publicada, MemberReview::submit($client, 5, 'Excelente.')->estado);

        $this->assertSame(ReviewStatusEnum::Pendiente, MemberReview::submit($client, 1, 'Cambié de idea.')->estado);
        $this->assertSame([], MemberReview::forLanding());

        $this->actingAs($admin);
        Livewire::test(SiteReviews::class)->callAction('publishReview', arguments: $read)->assertNotified('El socio cambió o borró su opinión');
        $this->assertSame([], MemberReview::forLanding());
        $this->assertSame(1, MemberReview::query()->count());
    }

    public function test_it_needs_stars_and_a_text_of_a_reasonable_length(): void
    {
        $form = Livewire::actingAs($this->member(), 'client')->test(MemberReviewForm::class);

        $form->set('texto', '   ')->call('save')->assertHasErrors(['estrellas', 'texto']);
        $form->set('estrellas', 6)->set('texto', str_repeat('a', 301))->call('save')->assertHasErrors(['estrellas', 'texto']);

        $this->assertSame(0, MemberReview::query()->count());
    }

    public function test_the_home_invites_after_eight_visits_and_does_not_insist(): void
    {
        $client = $this->member();
        Attendance::factory()->count(7)->for($client)->create();
        $dashboard = fn () => Livewire::actingAs($client->fresh(), 'client')->test(MemberDashboard::class);

        $dashboard()->assertDontSee('¿Cómo la estás pasando?');
        Attendance::factory()->for($client)->create();
        $dashboard()->assertSee('Ya viniste 8 veces.')->call('dismissReviewInvite')->assertDontSee('¿Cómo la estás pasando?');
        $dashboard()->assertDontSee('¿Cómo la estás pasando?');

        // Desde Mi cuenta puede opinar igual; las estrellas de la tarjeta llegan puestas.
        $this->actingAs($client, 'client')->get(route('member.account'))->assertSee('Dejar mi opinión');
        $this->get(route('member.review', ['estrellas' => 3]))->assertOk()->assertSee('value="3"', escape: false);
        $this->get(route('member.review', ['estrellas' => 9]))->assertSee('value="0"', escape: false);
    }

    public function test_the_member_can_delete_it_and_a_former_members_review_is_not_shown(): void
    {
        $admin = User::factory()->admin()->create();
        [$client, $former] = [$this->member(), $this->member()];
        foreach ([$client, $former] as $author) {
            $review = MemberReview::submit($author, 5, 'Excelente.');
            $review->review(ReviewStatusEnum::Publicada, $admin, $review->version());
        }
        $former->delete();
        $this->assertCount(1, MemberReview::forLanding());

        Livewire::actingAs($client, 'client')->test(MemberReviewForm::class)->assertSet('texto', 'Excelente.')
            ->call('delete')->assertSet('texto', '')->assertSet('estrellas', 0);

        $this->assertSame([], MemberReview::forLanding());
        $this->assertNotNull($client->fresh()->invitacion_opinion_cerrada_at);
    }

    public function test_a_coach_cannot_publish(): void
    {
        $review = MemberReview::submit($this->member(), 5, 'Excelente.');

        $this->actingAs(User::factory()->create())->get(SiteReviews::getUrl())->assertForbidden();
        $this->assertSame(ReviewStatusEnum::Pendiente, $review->fresh()->estado);
    }
}
