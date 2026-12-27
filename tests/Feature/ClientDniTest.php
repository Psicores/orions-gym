<?php

namespace Tests\Feature;

use App\Filament\Resources\Clients\Pages\EditClient;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ClientDniTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dni_is_stored_without_separators(): void
    {
        $this->assertSame('30111222', Client::factory()->create(['dni' => ' 30.111.222 '])->refresh()->dni);
        $this->assertSame('AB123456', Client::factory()->create(['dni' => 'AB-123.456'])->refresh()->dni);
    }

    public function test_the_panel_removes_the_dots(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create();

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->fillForm(['dni' => '30.111.222'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('30111222', $client->refresh()->dni);
    }

    public function test_the_panel_rejects_a_repeated_dni_written_with_dots(): void
    {
        $this->actingAs(User::factory()->create());
        Client::factory()->create(['dni' => '30111222']);
        $client = Client::factory()->create();

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->fillForm(['dni' => '30.111.222'])
            ->call('save')
            ->assertHasFormErrors(['dni' => 'unique']);
    }

    public function test_the_migration_cleans_existing_dnis_and_leaves_duplicates(): void
    {
        [$dotted, $duplicate, $clean] = Client::factory()->count(3)->create()->all();
        // Directo en la tabla, como quedaron los cargados antes de este cambio.
        DB::table('clients')->where('id', $dotted->id)->update(['dni' => '30.111.222']);
        DB::table('clients')->where('id', $duplicate->id)->update(['dni' => '30.111.333']);
        DB::table('clients')->where('id', $clean->id)->update(['dni' => '30111333']);

        (require database_path('migrations/2026_12_27_130000_remove_separators_from_dni_in_clients_table.php'))->up();

        $this->assertSame('30111222', $dotted->refresh()->dni);
        $this->assertSame('30.111.333', $duplicate->refresh()->dni);
        $this->assertSame('30111333', $clean->refresh()->dni);
    }
}
