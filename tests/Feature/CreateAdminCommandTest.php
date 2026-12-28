<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_user(): void
    {
        $this->artisan('app:create-admin', [
            'email' => 'admin@example.com',
            '--name' => 'Администратор',
            '--password' => 'secret-password',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('Администратор', $user->name);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_it_updates_an_existing_admin_password(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'name' => 'Старое имя',
            'password' => 'old-password',
        ]);

        $this->artisan('app:create-admin', [
            'email' => 'admin@example.com',
            '--name' => 'Новое имя',
            '--password' => 'new-password',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('Новое имя', $user->name);
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertSame(1, User::query()->count());
    }

    public function test_it_rejects_an_invalid_email_and_short_password(): void
    {
        $this->artisan('app:create-admin', [
            'email' => 'not-an-email',
            '--password' => 'short',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_can_create_a_read_only_demo_user(): void
    {
        $this->artisan('app:create-admin', [
            'email' => 'demo@example.com',
            '--name' => 'Демо',
            '--password' => 'secret-password',
            '--demo' => true,
        ])->assertSuccessful();

        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->assertTrue($user->isDemo());
    }
}
