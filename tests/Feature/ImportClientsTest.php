<?php

namespace Tests\Feature;

use App\Enums\ClientStatusEnum;
use App\Enums\MembershipStatusEnum;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ImportClientsTest extends TestCase
{
    use RefreshDatabase;

    private const string HEADER = 'dni,apellido,nombre,plan,vencimiento,celular,email,fecha_nacimiento';

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'socios');
        $this->travelTo('2026-12-27 10:00:00');
        Plan::factory()->create(['nombre' => 'Pase libre', 'creditos_otorgados' => 999]);
        Plan::factory()->create(['nombre' => '3 días', 'creditos_otorgados' => 12]);
    }

    protected function tearDown(): void
    {
        unlink($this->path);

        parent::tearDown();
    }

    /** Escribe el CSV y devuelve los argumentos del comando. */
    private function csv(string ...$rows): array
    {
        file_put_contents($this->path, implode("\n", [self::HEADER, ...$rows]));

        return ['archivo' => $this->path, '--plan' => ['3_por_semana=3 días']];
    }

    public function test_it_imports_clients_with_their_membership(): void
    {
        $this->artisan('clients:import', $this->csv(
            '30.111.222,Prueba,Ana,3_por_semana,2027-01-31,5492804123456,Ana@Example.com,1990-05-10',
            '30111223,Prueba,Beto,pase_libre,2026-12-26,5492804123457,beto@example.com,1991-05-10',
            '30111224,Prueba,Caro,pase_libre,2026-12-27,5492804123458,caro@example.com,1992-05-10',
        ))->assertSuccessful();

        $ana = Client::query()->where('dni', '30111222')->sole();
        $this->assertSame('+5492804123456', $ana->cel);
        $this->assertSame('ana@example.com', $ana->email);
        $this->assertSame('1990-05-10', $ana->fecha_nacimiento->toDateString());
        $this->assertSame(ClientStatusEnum::Entrenando, $ana->estado);
        $this->assertSame('2027-01-31', $ana->fecha_vencimiento->toDateString());
        $this->assertFalse($ana->acepta_avisos_whatsapp);

        $membership = $ana->memberships()->sole();
        $this->assertSame('3 días', $membership->plan->nombre);
        $this->assertSame('2026-12-31', $membership->fecha_inicio->toDateString());
        $this->assertSame(12, $membership->creditos_disponibles);

        // Venció ayer: En pausa. Vence hoy: todavía entrena.
        $beto = Client::query()->where('dni', '30111223')->sole();
        $this->assertSame(ClientStatusEnum::EnPausa, $beto->estado);
        $this->assertSame(MembershipStatusEnum::EnPausa, $beto->memberships()->sole()->estado);
        $this->assertSame(ClientStatusEnum::Entrenando, Client::query()->where('dni', '30111224')->sole()->estado);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_missing_or_invalid_optional_data_is_left_empty(): void
    {
        $this->artisan('clients:import', $this->csv(
            '30111222,Prueba,Ana,pase_libre,2027-01-10,,,',
            '30111223,Prueba,Beto,pase_libre,2027-01-10,280-1,no-es-un-email,1990-02-31',
        ))->assertSuccessful();

        $this->assertSame(2, Client::query()->whereNull('email')->whereNull('cel')->whereNull('fecha_nacimiento')->count());
        $this->assertSame(2, Membership::query()->count());
    }

    public function test_an_unknown_plan_imports_the_client_without_membership(): void
    {
        $this->artisan('clients:import', $this->csv('30111222,Prueba,Ana,semana,2027-01-10,,ana@example.com,1990-05-10'))
            ->expectsOutput('Socios importados: 1 (1 sin membresía). DNI ya existentes: 0. Filas inválidas: 0.')
            ->assertSuccessful();

        $this->assertSame(ClientStatusEnum::Inactivo, Client::query()->sole()->estado);
        $this->assertSame(0, Membership::query()->count());
    }

    public function test_it_skips_invalid_rows_and_existing_dnis(): void
    {
        $deleted = Client::factory()->create(['dni' => '30111222', 'nombre' => 'Original']);
        $deleted->delete();

        $this->artisan('clients:import', $this->csv(
            '30111222,Prueba,Ana,pase_libre,2027-01-10,,,',
            ',Prueba,Beto,pase_libre,2027-01-10,,,',
            '30111224,Prueba,Caro,pase_libre,2027-01-10,,,',
            '30111224,Prueba,Repetida,pase_libre,2027-01-10,,,',
        ))
            ->expectsOutput('Socios importados: 1 (0 sin membresía). DNI ya existentes: 2. Filas inválidas: 1.')
            ->assertSuccessful();

        $this->assertSame('Original', $deleted->refresh()->nombre);
        $this->assertSame('Caro', Client::query()->sole()->nombre);
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('clients:import', [...$this->csv('30111222,Prueba,Ana,pase_libre,2027-01-10,,,'), '--dry-run' => true])
            ->expectsOutput('Simulación: no se guardó nada.')
            ->assertSuccessful();

        $this->assertSame(0, Client::query()->count());
        $this->assertSame(0, Membership::query()->count());
    }

    public function test_it_rejects_a_wrong_plan_equivalence_and_a_csv_without_columns(): void
    {
        $arguments = $this->csv('30111222,Prueba,Ana,pase_libre,2027-01-10,,,');
        $this->artisan('clients:import', [...$arguments, '--plan' => ['semana=No existe']])->assertFailed();

        file_put_contents($this->path, "dni,nombre\n30111222,Ana");
        $this->artisan('clients:import', ['archivo' => $this->path])->assertFailed();

        $this->assertSame(0, Client::query()->count());
    }

    public function test_a_client_without_email_or_birth_date_can_be_viewed_and_edited(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create(['email' => null, 'fecha_nacimiento' => null]);

        Livewire::test(ViewClient::class, ['record' => $client->getRouteKey()])
            ->assertOk()
            ->assertSee('Sin cargar')
            ->assertDontSeeHtml('mailto:');

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->fillForm(['nombre' => 'Nuevo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Nuevo', $client->refresh()->nombre);
        $this->assertNull($client->email);
    }

    public function test_a_client_with_email_and_birth_date_cannot_lose_them_when_edited(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->fillForm(['email' => null, 'fecha_nacimiento' => null])
            ->call('save')
            ->assertHasFormErrors(['email' => 'required', 'fecha_nacimiento' => 'required']);
    }
}
