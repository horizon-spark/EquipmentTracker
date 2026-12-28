<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Location;
use App\Models\Service;
use App\Models\Supply;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetDemoDataCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_restores_demo_data_and_preserves_users(): void
    {
        $this->seed(DemoDataSeeder::class);

        User::factory()->create(['email' => 'admin@example.com']);

        $initialStock = Supply::query()
            ->orderBy('name_supplies')
            ->pluck('quantity', 'name_supplies')
            ->all();

        Location::factory()->create();
        Supply::query()->firstOrFail()->update(['quantity' => 1]);
        Equipment::query()->firstOrFail()->update(['inv_number' => 'CHANGED-INV']);
        Service::query()->firstOrFail()->delete();

        $this->artisan('app:reset-demo', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseCount('location', 5);
        $this->assertDatabaseCount('employee', 15);
        $this->assertDatabaseCount('type_equipment', 10);
        $this->assertDatabaseCount('supplies', 10);
        $this->assertDatabaseCount('equipment', 30);
        $this->assertDatabaseCount('service', 25);

        $this->assertDatabaseHas('equipment', ['inv_number' => 'INV-0001']);
        $this->assertDatabaseMissing('equipment', ['inv_number' => 'CHANGED-INV']);
        $this->assertSame(
            $initialStock,
            Supply::query()
                ->orderBy('name_supplies')
                ->pluck('quantity', 'name_supplies')
                ->all(),
        );

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
    }

    public function test_it_updates_demo_user_from_config(): void
    {
        $this->seed(DemoDataSeeder::class);

        config([
            'demo.user.email' => 'demo@example.com',
            'demo.user.name' => 'Демо-пользователь',
            'demo.user.password' => 'demo-password',
        ]);

        $this->artisan('app:reset-demo', ['--force' => true])->assertSuccessful();

        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->assertSame('Демо-пользователь', $user->name);
        $this->assertTrue(Hash::check('demo-password', $user->password));
        $this->assertTrue($user->isDemo());
    }

    public function test_it_requires_confirmation_without_force_option(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->artisan('app:reset-demo')
            ->expectsConfirmation('Сбросить все демонстрационные данные к исходным?', 'no')
            ->assertFailed();

        $this->assertDatabaseCount('location', 5);
        $this->assertDatabaseCount('equipment', 30);
    }
}
