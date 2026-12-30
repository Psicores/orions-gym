<?php

namespace Tests\Feature;

use App\Enums\HealthCertificateStatusEnum;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Livewire\MemberDashboard;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ORI-15: vencimiento del certificado de salud.
 */
class HealthCertificateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A la tarde: el día del vencimiento tiene que valer hasta la medianoche.
        $this->travelTo('2027-01-10 18:30');
    }

    /** @return array<string, array{0: string|null, 1: string|null, 2: HealthCertificateStatusEnum}> */
    public static function situations(): array
    {
        return [
            'sin nada' => [null, null, HealthCertificateStatusEnum::Missing],
            'archivo sin fecha (los que ya existían)' => ['c.pdf', null, HealthCertificateStatusEnum::Undated],
            'venció ayer' => ['c.pdf', '2027-01-09', HealthCertificateStatusEnum::Expired],
            'vence hoy' => ['c.pdf', '2027-01-10', HealthCertificateStatusEnum::Expiring],
            'vence en 30 días' => ['c.pdf', '2027-02-09', HealthCertificateStatusEnum::Expiring],
            'vence en 31 días' => ['c.pdf', '2027-02-10', HealthCertificateStatusEnum::Valid],
            'en papel, solo con fecha' => [null, '2027-06-01', HealthCertificateStatusEnum::Valid],
        ];
    }

    #[DataProvider('situations')]
    public function test_the_status_and_the_filter_agree(?string $path, ?string $expiration, HealthCertificateStatusEnum $expected): void
    {
        $client = Client::factory()->create(['certificado_salud_path' => $path, 'certificado_salud_vencimiento' => $expiration])->fresh();

        $this->assertSame($expected, $client->healthCertificateStatus());
        foreach (HealthCertificateStatusEnum::cases() as $status) {
            $this->assertSame($status === $expected ? 1 : 0, Client::query()->withHealthCertificateStatus($status)->count(), $status->value);
        }
    }

    public function test_the_list_filters_and_the_record_shows_the_date(): void
    {
        $this->actingAs(User::factory()->create());
        $expired = Client::factory()->create(['certificado_salud_vencimiento' => '2027-01-01']);
        $missing = Client::factory()->create();

        Livewire::test(ListClients::class)
            ->assertCanSeeTableRecords([$expired, $missing])
            ->filterTable('certificado_salud', HealthCertificateStatusEnum::Expired->value)
            ->assertCanSeeTableRecords([$expired])
            ->assertCanNotSeeTableRecords([$missing]);

        Livewire::test(EditClient::class, ['record' => $missing->getKey()])
            ->fillForm(['certificado_salud_vencimiento' => '2027-12-31'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('2027-12-31', $missing->fresh()->certificado_salud_vencimiento->toDateString());

        Livewire::test(ViewClient::class, ['record' => $missing->getKey()])->assertSee('Vigente')->assertSee('31/12/2027');
    }

    public function test_the_portal_warns_only_when_it_expired_or_is_about_to(): void
    {
        $client = Client::factory()->entrenando()->create();
        $portal = fn () => Livewire::actingAs($client->fresh(), 'client')->test(MemberDashboard::class);

        $portal()->assertDontSee('Tu certificado de salud');
        $client->update(['certificado_salud_vencimiento' => '2027-01-09']);
        $portal()->assertSee('Venció el 09/01/2027');
        $client->update(['certificado_salud_vencimiento' => '2027-01-10']);
        $portal()->assertSee('Vence el 10/01/2027');
        $client->update(['certificado_salud_vencimiento' => '2028-01-10']);
        $portal()->assertDontSee('Tu certificado de salud');
    }

    public function test_an_expired_certificate_does_not_block_the_entry(): void
    {
        $client = Client::factory()->entrenando()->create(['certificado_salud_vencimiento' => '2026-01-01']);
        Membership::factory()->for($client)->create(['fecha_inicio' => '2027-01-01', 'fecha_vencimiento' => '2027-02-01', 'creditos_disponibles' => 5]);

        $client->fresh()->registerAttendance();

        $this->assertSame(1, $client->attendances()->count());
    }
}
