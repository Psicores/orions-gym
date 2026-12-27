<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\UserManual;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_are_profes(): void
    {
        $user = User::query()->create(['name' => 'Profe', 'email' => 'profe@example.com', 'password' => 'secreto-123'])->refresh();

        $this->assertSame(UserRoleEnum::Profe, $user->role);
        $this->assertFalse($user->isSiteAdmin());
    }

    public function test_the_seeder_creates_the_env_account_as_admin(): void
    {
        config(['app.admin' => ['name' => 'Dueño', 'email' => 'dueno@example.com', 'password' => 'secreto-123']]);

        $this->seed();

        $this->assertSame(UserRoleEnum::Admin, User::query()->where('email', 'dueno@example.com')->sole()->role);
    }

    public function test_only_admins_see_the_manual(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(UserManual::getUrl())
            ->assertOk();

        $this->actingAs(User::factory()->create())
            ->get(UserManual::getUrl())
            ->assertForbidden();
    }
}
