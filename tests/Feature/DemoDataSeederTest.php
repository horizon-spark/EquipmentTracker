<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Supply;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_seeder_creates_consistent_test_data(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertDatabaseCount('location', 5);
        $this->assertDatabaseCount('employee', 15);
        $this->assertDatabaseCount('type_equipment', 10);
        $this->assertDatabaseCount('supplies', 10);
        $this->assertDatabaseCount('equipment', 30);
        $this->assertDatabaseCount('service', 25);

        $this->assertSame(20, Equipment::whereNotNull('id_employee')->count());
        $this->assertSame(10, Equipment::whereNull('id_employee')->count());
        $this->assertSame(5, Equipment::whereNull('serial_number')->count());

        $this->assertGreaterThan(0, DB::table('service_supplies')->count());
        $this->assertSame(
            0,
            DB::table('service_supplies')->where('quantity_used', '<=', 0)->count()
        );
        $this->assertSame(
            0,
            DB::table('supplies')->where('quantity', '<', 0)->count()
        );
    }

    public function test_demo_data_seeder_is_idempotent(): void
    {
        $this->seed(DemoDataSeeder::class);

        $counts = [
            'location' => 5,
            'employee' => 15,
            'type_equipment' => 10,
            'supplies' => 10,
            'equipment' => 30,
            'service' => 25,
        ];

        $pivotCount = DB::table('service_supplies')->count();
        $stock = Supply::query()->orderBy('id_supply')->pluck('quantity')->all();

        $this->seed(DemoDataSeeder::class);

        foreach ($counts as $table => $expected) {
            $this->assertDatabaseCount($table, $expected);
        }

        $this->assertSame($pivotCount, DB::table('service_supplies')->count());
        $this->assertSame(
            $stock,
            Supply::query()->orderBy('id_supply')->pluck('quantity')->all(),
        );
    }

    public function test_database_seeder_does_not_create_demo_data_in_production(): void
    {
        $this->app['env'] = 'production';

        (new DatabaseSeeder)->run();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('location', 0);
        $this->assertDatabaseCount('equipment', 0);
    }
}
