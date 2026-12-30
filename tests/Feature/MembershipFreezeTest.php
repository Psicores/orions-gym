<?php

namespace Tests\Feature;

use App\Enums\ClientStatusEnum;
use App\Enums\MembershipStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Filament\Resources\Clients\Actions\FreezeMembershipAction;
use App\Filament\Resources\Clients\Actions\GrantCourtesyAction;
use App\Filament\Resources\Clients\Actions\RegisterPaymentAction;
use App\Filament\Resources\Clients\Actions\UnfreezeMembershipAction;
use App\Filament\Resources\Clients\Actions\WhatsAppNoticeAction;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Clients\RelationManagers\MembershipsRelationManager;
use App\Filament\Widgets\ClientsToCollect;
use App\Filament\Widgets\ReceptionStats;
use App\Livewire\MemberCheckIn;
use App\Livewire\MemberDashboard;
use App\Models\AccessPoint;
use App\Models\Client;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\PaymentCorrectionService;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ORI-04: congelar la membresía por vacaciones o lesión, sin perder días ni clases.
 */
class MembershipFreezeTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Client $client;

    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-02 10:00');
        $this->staff = User::factory()->create(['name' => 'Caro Recepción']);
        $this->client = Client::factory()->entrenando()->create(['acepta_avisos_whatsapp' => true]);
        // Vence en 10 días y le quedan 7 de sus 12 clases (plan fijo: un pase libre no reinicia créditos).
        $this->membership = Membership::factory()->for($this->client)->for(Plan::factory()->state(['creditos_otorgados' => 12]))->create([
            'fecha_inicio' => '2026-12-12',
            'fecha_vencimiento' => '2027-01-12',
            'creditos_disponibles' => 7,
        ]);
    }

    /** Corre las tres tareas de la madrugada, en su orden. */
    private function runNightlyCommands(): void
    {
        $this->artisan('memberships:resume-frozen')->assertSuccessful();
        $this->artisan('memberships:update-completed-cycles')->assertSuccessful();
        $this->artisan('memberships:renew-credits')->assertSuccessful();
        $this->membership->refresh();
        $this->client->refresh();
    }

    public function test_it_comes_back_alone_on_the_expected_date_without_losing_days_or_credits(): void
    {
        $this->membership->freeze(today()->addDays(15), 'Vacaciones', $this->staff);

        // Pasan las noches, también la del vencimiento original: nadie la toca.
        foreach (['2027-01-03', '2027-01-13', '2027-01-16'] as $day) {
            $this->travelTo("{$day} 01:00");
            $this->runNightlyCommands();
            $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->estado);
            $this->assertSame(ClientStatusEnum::Congelado, $this->client->estado);
            $this->assertSame('2027-01-12', $this->membership->fecha_vencimiento->toDateString());
        }

        // Congeló 15 días: vuelve a vencer 10 días después de reanudar.
        $this->travelTo('2027-01-17 01:00');
        $this->runNightlyCommands();
        $this->assertSame(MembershipStatusEnum::Entrenando, $this->membership->estado);
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
        $this->assertSame(7, $this->membership->creditos_disponibles);
        $this->assertSame(ClientStatusEnum::Entrenando, $this->client->estado);
        $this->assertSame('2027-01-27', $this->client->fecha_vencimiento->toDateString());

        // Quedó registrado que volvió sola.
        $freeze = MembershipFreeze::query()->sole();
        $this->assertSame('2027-01-17', $freeze->reanudada_el->toDateString());
        $this->assertNull($freeze->reanudada_por_user_id);

        // Correrlo otra vez no suma días.
        $this->runNightlyCommands();
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
    }

    public function test_coming_back_earlier_only_adds_the_days_really_frozen(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        $this->travelTo('2027-01-06 18:30');
        $freeze = $this->membership->fresh()->unfreeze($this->staff);

        $this->assertSame(4, $freeze->days());
        $this->assertSame($this->staff->id, $freeze->reanudada_por_user_id);
        $this->assertSame('2027-01-16', $this->membership->fresh()->fecha_vencimiento->toDateString());

        // Se puede volver a congelar, y el mismo día no suma nada.
        $this->membership->fresh()->freeze(today()->addDays(5), null, $this->staff);
        $this->membership->fresh()->unfreeze($this->staff);
        $this->assertSame('2027-01-16', $this->membership->fresh()->fecha_vencimiento->toDateString());
    }

    public function test_if_the_cron_missed_nights_the_next_one_fixes_it_without_giving_or_taking_days(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        // Tenía que volver el 17; el cron recién corre el 20.
        $this->travelTo('2027-01-20 01:00');
        $this->runNightlyCommands();
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
        $this->assertSame(MembershipStatusEnum::Entrenando, $this->membership->estado);
    }

    public function test_if_the_cron_was_down_past_the_new_end_date_the_same_night_closes_the_cycle(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        $this->travelTo('2027-02-10 01:00');
        $this->runNightlyCommands();
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
        $this->assertSame(MembershipStatusEnum::EnPausa, $this->membership->estado);
        $this->assertSame(ClientStatusEnum::EnPausa, $this->client->estado);
    }

    public function test_the_resume_task_runs_before_the_cycle_close(): void
    {
        $expressionOf = fn (string $command): ?string => collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, $command))?->expression;

        $this->assertSame('55 0 * * *', $expressionOf('memberships:resume-frozen'));
        $this->assertSame('0 1 * * *', $expressionOf('memberships:update-completed-cycles'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: int}>
     */
    public static function invalidFreezes(): array
    {
        return [
            'en pausa' => [['estado' => MembershipStatusEnum::EnPausa], 5],
            'con cortesía' => [['estado' => MembershipStatusEnum::ActivoFlex], 5],
            'cerrada' => [['estado' => MembershipStatusEnum::Vencida], 5],
            'con la fecha pasada' => [['fecha_vencimiento' => '2027-01-01'], 5],
            'que todavía no empezó' => [['fecha_inicio' => '2027-01-03', 'fecha_vencimiento' => '2027-02-03'], 5],
            'vuelta hoy' => [[], 0],
            'vuelta en el pasado' => [[], -3],
            'más del tope' => [[], 31],
        ];
    }

    #[DataProvider('invalidFreezes')]
    public function test_it_rejects_what_cannot_be_frozen(array $attributes, int $days): void
    {
        $this->membership->update($attributes);

        try {
            $this->membership->freeze(today()->addDays($days), null, $this->staff);
            $this->fail('Tenía que rechazarlo.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, MembershipFreeze::query()->count());
        }
    }

    public function test_the_limit_is_configurable_and_the_end_date_itself_can_be_frozen(): void
    {
        config(['gym.freeze_max_days' => 60]);
        $this->membership->update(['fecha_vencimiento' => today()]);

        $this->membership->freeze(today()->addDays(60), null, $this->staff);

        $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->estado);
    }

    public function test_a_frozen_membership_cannot_be_frozen_paid_renewed_or_given_a_courtesy(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        $attempts = [
            fn () => $this->membership->freeze(today()->addDays(5), null, $this->staff),
            fn () => $this->client->registerPayment($this->membership, '1000', PaymentMethodEnum::Efectivo, $this->staff),
            fn () => $this->membership->renewCycle(today()),
            fn () => $this->membership->grantCourtesy(),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                $this->fail('Tenía que rechazarlo.');
            } catch (InvalidArgumentException) {
                $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->fresh()->estado);
            }
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('membership_freezes', 1);
        $this->assertFalse($this->membership->hasCompletedCycle());
        $this->travelTo('2027-01-14');
        $this->assertFalse($this->membership->hasCompletedCycle());
        $this->assertSame(0, Membership::query()->completedCycle()->count());
    }

    public function test_resuming_twice_does_not_add_days(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);
        $this->travelTo('2027-01-05');
        // Dos personas con la misma ficha abierta.
        [$first, $second] = [$this->membership->fresh(), $this->membership->fresh()];
        $first->unfreeze($this->staff);

        try {
            $second->unfreeze($this->staff);
            $this->fail('Tenía que rechazarlo.');
        } catch (InvalidArgumentException) {
            $this->assertSame('2027-01-15', $this->membership->fresh()->fecha_vencimiento->toDateString());
        }
    }

    public function test_the_check_in_says_it_is_frozen_and_does_not_register_anything(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);
        $accessPoint = AccessPoint::factory()->create();

        Livewire::actingAs($this->client->fresh(), 'client')
            ->test(MemberCheckIn::class, ['token' => $accessPoint->token])
            ->call('confirmar')
            ->assertSet('resultado', 'error')
            ->assertSee('Tu membresía está congelada hasta el 17/01')
            ->assertDontSee('Cuota vencida');

        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame(7, $this->membership->fresh()->creditos_disponibles);
    }

    public function test_on_the_return_date_the_member_gets_in_even_if_the_cron_did_not_run(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        $this->travelTo('2027-01-17 08:00');
        $this->client->fresh()->registerAttendance();

        $this->membership->refresh();
        $this->assertSame(6, $this->membership->creditos_disponibles);
        $this->assertSame(MembershipStatusEnum::Entrenando, $this->membership->estado);
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
        $this->assertSame(ClientStatusEnum::Entrenando, $this->client->fresh()->estado);
    }

    public function test_a_member_with_another_membership_that_gives_access_is_not_left_out(): void
    {
        // Otra más vieja, que también lo deja entrar y vence antes.
        $other = Membership::factory()->for($this->client)->create(['fecha_inicio' => '2026-12-05', 'fecha_vencimiento' => '2027-01-05', 'creditos_disponibles' => 3]);

        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        $client = $this->client->fresh();
        $this->assertSame(ClientStatusEnum::Entrenando, $client->estado);
        $this->assertTrue($client->currentMembership->is($other));
        // Su vencimiento es el de la que corre, no el de la congelada.
        $this->assertSame('2027-01-05', $client->fecha_vencimiento->toDateString());
        $client->registerAttendance();
        $this->assertSame(2, $other->fresh()->creditos_disponibles);

        // Sin la otra, la vigente vuelve a ser la congelada.
        $other->update(['estado' => MembershipStatusEnum::Vencida]);
        $this->assertTrue($client->fresh()->currentMembership->is($this->membership));
    }

    public function test_the_desk_does_not_count_a_frozen_member_as_debtor(): void
    {
        $this->actingAs($this->staff);
        $this->travelTo('2027-01-08');
        $this->membership->freeze(today()->addDays(20), null, $this->staff);

        // Ni por vencer (vencía en 4 días) ni, después, vencida.
        foreach (['2027-01-08', '2027-01-20'] as $day) {
            $this->travelTo($day);
            $this->runNightlyCommands();
            Livewire::test(ClientsToCollect::class)->assertCanNotSeeTableRecords([$this->client]);
            Livewire::test(ReceptionStats::class)->assertSeeInOrder(['Deben la cuota', '0', 'Vencen en 7 días', '0']);
        }

        $this->assertNull($this->client->whatsAppNoticeUrl());
        Livewire::test(ListClients::class)->set('activeTab', 'congelado')->assertCanSeeTableRecords([$this->client])->assertDontSee('Venció');
        Livewire::test(ViewClient::class, ['record' => $this->client->getRouteKey()])->assertActionDisabled(WhatsAppNoticeAction::class);
    }

    public function test_a_profe_freezes_and_resumes_from_the_client_page(): void
    {
        $this->actingAs($this->staff);

        Livewire::test(ViewClient::class, ['record' => $this->client->getRouteKey()])
            ->assertActionVisible(FreezeMembershipAction::class)
            ->assertActionHidden(UnfreezeMembershipAction::class)
            ->callAction(FreezeMembershipAction::class, ['vuelta' => '2027-02-02'])
            ->assertHasActionErrors(['vuelta']);

        Livewire::test(ViewClient::class, ['record' => $this->client->getRouteKey()])
            ->callAction(FreezeMembershipAction::class, ['vuelta' => '2027-02-01', 'motivo' => 'Lesión de rodilla'])
            ->assertHasNoActionErrors()
            ->assertActionHidden(FreezeMembershipAction::class)
            ->assertActionHidden(GrantCourtesyAction::class)
            ->assertActionDisabled(RegisterPaymentAction::class)
            ->assertSee('Congelada hasta')
            ->assertSee('Desde el 02/01/2027, vuelve el 01/02/2027 · Lesión de rodilla · Congeló Caro Recepción');

        $this->travelTo('2027-01-04 12:00');
        Livewire::test(ViewClient::class, ['record' => $this->client->getRouteKey()])
            ->callAction(UnfreezeMembershipAction::class)
            ->assertNotified('Membresía reanudada')
            ->assertActionHidden(UnfreezeMembershipAction::class)
            ->assertSee('02/01/2027 al 04/01/2027 (2 días)');

        $this->assertSame('2027-01-14', $this->membership->fresh()->fecha_vencimiento->toDateString());
    }

    public function test_the_row_of_a_frozen_membership_only_offers_to_resume_it(): void
    {
        $this->actingAs($this->staff);
        $tab = fn () => Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->client, 'pageClass' => ViewClient::class]);

        $tab()->callAction(TestAction::make(FreezeMembershipAction::class)->table($this->membership), ['vuelta' => '2027-01-10'])->assertHasNoActionErrors();

        $tab()
            ->assertActionVisible(TestAction::make(UnfreezeMembershipAction::class)->table($this->membership))
            ->assertActionHidden(TestAction::make(RegisterPaymentAction::class)->table($this->membership))
            ->assertActionHidden(TestAction::make(EditAction::class)->table($this->membership))
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->membership));
    }

    public function test_frozen_cannot_be_chosen_by_hand(): void
    {
        $this->actingAs($this->staff);

        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->client, 'pageClass' => ViewClient::class])
            ->callAction(TestAction::make(EditAction::class)->table($this->membership), ['estado' => 'congelada'])
            ->assertHasFormErrors(['estado']);

        $this->assertSame(MembershipStatusEnum::Entrenando, $this->membership->fresh()->estado);
    }

    public function test_the_portal_shows_until_when_it_is_frozen(): void
    {
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        // También con el vencimiento original ya pasado.
        $this->travelTo('2027-01-14');
        Livewire::actingAs($this->client->fresh(), 'client')
            ->test(MemberDashboard::class)
            ->assertSee('Congelada')
            ->assertSee('Tu membresía está congelada hasta el 17/01')
            ->assertSee('17/01/2027')
            ->assertDontSee('Venció');
    }

    public function test_a_prepaid_month_waits_and_the_current_one_keeps_its_credits(): void
    {
        // Paga el mes que viene: el actual termina el 12/01 y vence el 12/02.
        $this->client->registerPayment($this->membership, '30000', PaymentMethodEnum::Efectivo, $this->staff, adelantaMes: true);
        $this->assertNotNull($this->membership->creditsResetNotice());
        $this->membership->freeze(today()->addDays(15), null, $this->staff);
        $this->assertNull($this->membership->creditsResetNotice());

        // Pasa el fin del mes en curso estando congelada: el adelantado no arranca.
        $this->travelTo('2027-01-14 01:00');
        $this->runNightlyCommands();
        $this->assertSame(7, $this->membership->creditos_disponibles);
        $this->assertFalse($this->membership->startPrepaidCycles());

        // Vuelve con las clases y los días que le quedaban, y el mes pago corrido.
        $this->travelTo('2027-01-17 01:00');
        $this->runNightlyCommands();
        $this->assertSame(7, $this->membership->creditos_disponibles);
        $this->assertSame('2027-01-27', $this->membership->fin_ciclo_actual->toDateString());
        $this->assertSame('2027-02-27', $this->membership->fecha_vencimiento->toDateString());

        // El siguiente arranca cuando termina el actual.
        $this->travelTo('2027-01-28 01:00');
        $this->runNightlyCommands();
        $this->assertSame($this->membership->plan->creditos_otorgados, $this->membership->creditos_disponibles);
        $this->assertSame('2027-02-27', $this->membership->fecha_vencimiento->toDateString());
    }

    public function test_the_balance_of_a_frozen_membership_can_be_paid_but_not_a_month(): void
    {
        $this->actingAs($this->staff);
        $this->membership->update(['saldo_pendiente' => '20000', 'saldo_vence' => '2027-01-09']);
        $this->membership->freeze(today()->addDays(15), null, $this->staff);
        $this->client->refresh();

        // Aparece en "Para cobrar" solo por lo que debe.
        Livewire::test(ClientsToCollect::class)->assertCanSeeTableRecords([$this->client]);
        Livewire::test(ReceptionStats::class)->assertSeeInOrder(['Deben la cuota', '0', 'Vencen en 7 días', '0']);

        // No ofrece otra cosa que el saldo.
        $page = fn () => Livewire::test(ViewClient::class, ['record' => $this->client->getRouteKey()]);
        $page()->callAction(RegisterPaymentAction::class, ['mes' => 'nuevo', 'monto' => '20000'])->assertHasActionErrors(['mes']);
        $page()->callAction(RegisterPaymentAction::class, ['mes' => 'proximo', 'monto' => '20000'])->assertHasActionErrors(['mes']);
        $page()->mountAction(RegisterPaymentAction::class)
            ->assertActionDataSet(['mes' => 'saldo', 'monto' => '20000.00'])
            ->assertMountedActionModalSee('La membresía sigue congelada.')
            ->assertMountedActionModalDontSee('Mes nuevo');

        // Paga una parte desde la fila, y después el resto.
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->client, 'pageClass' => ViewClient::class])
            ->callAction(TestAction::make(RegisterPaymentAction::class)->table($this->membership), ['monto' => '5000', 'saldo_vence' => '2027-01-11'])
            ->assertHasNoActionErrors();
        $this->assertSame('15000.00', $this->membership->fresh()->saldo_pendiente);
        $page()->callAction(RegisterPaymentAction::class)->assertHasNoActionErrors()->assertActionDisabled(RegisterPaymentAction::class);

        // Sigue congelada, con las mismas fechas y créditos.
        $this->membership->refresh();
        $this->assertSame('0.00', $this->membership->saldo_pendiente);
        $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->estado);
        $this->assertSame('2027-01-12', $this->membership->fecha_vencimiento->toDateString());
        $this->assertSame(7, $this->membership->creditos_disponibles);
        $this->assertSame(ClientStatusEnum::Congelado, $this->client->fresh()->estado);
        Livewire::test(ClientsToCollect::class)->assertCanNotSeeTableRecords([$this->client]);

        // Y esos pagos no la renuevan al volver.
        $this->travelTo('2027-01-17 01:00');
        $this->runNightlyCommands();
        $this->assertSame('2027-01-27', $this->membership->fecha_vencimiento->toDateString());
    }

    public function test_voiding_a_payment_of_a_frozen_membership(): void
    {
        $corrections = app(PaymentCorrectionService::class);
        $prepaid = $this->client->registerPayment($this->membership, '30000', PaymentMethodEnum::Efectivo, $this->staff, adelantaMes: true);
        $this->membership->freeze(today()->addDays(15), null, $this->staff);

        // Adelantó un mes: se lo saca y sigue congelada.
        $this->assertNull($corrections->void($prepaid, $this->staff, 'Cargado al socio equivocado'));
        $this->membership->refresh();
        $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->estado);
        $this->assertSame('2027-01-12', $this->membership->fecha_vencimiento->toDateString());
        $this->assertNull($this->membership->fin_ciclo_actual);

        // Renovó el mes: se anula, pero avisa que hay que revisarla a mano.
        $this->membership->unfreeze($this->staff);
        $this->membership->update(['estado' => MembershipStatusEnum::EnPausa]);
        $renewal = $this->client->fresh()->registerPayment($this->membership, '30000', PaymentMethodEnum::Efectivo, $this->staff);
        $this->membership->freeze(today()->addDays(15), null, $this->staff);
        $this->assertNotNull($corrections->void($renewal, $this->staff, 'No correspondía'));
        $this->assertSame(MembershipStatusEnum::Congelada, $this->membership->fresh()->estado);
    }
}
