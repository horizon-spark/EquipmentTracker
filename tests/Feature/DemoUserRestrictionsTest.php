<?php

namespace Tests\Feature;

use App\Filament\Resources\Equipment\EquipmentResource;
use App\Filament\Resources\Equipment\Pages\ListEquipment;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class DemoUserRestrictionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_user_can_view_equipment_list_but_gets_403_on_create_and_edit_pages(): void
    {
        $demo = User::factory()->demo()->create();
        $equipment = Equipment::factory()->create();

        $this->actingAs($demo);

        $this->get('/admin/equipment')->assertOk();
        $this->get('/admin/equipment/create')->assertForbidden();
        $this->get("/admin/equipment/{$equipment->id_equipment}/edit")->assertForbidden();
    }

    public function test_demo_user_has_read_only_policy_and_no_modify_data_ability(): void
    {
        $demo = User::factory()->demo()->create();
        $equipment = Equipment::factory()->create();

        $this->actingAs($demo);

        $this->assertTrue(EquipmentResource::canViewAny());
        $this->assertTrue(EquipmentResource::canView($equipment));
        $this->assertFalse(EquipmentResource::canCreate());
        $this->assertFalse(EquipmentResource::canEdit($equipment));
        $this->assertFalse(EquipmentResource::canDelete($equipment));
        $this->assertFalse(EquipmentResource::canDeleteAny());
        $this->assertFalse(Gate::forUser($demo)->allows('modify-data'));
    }

    public function test_admin_user_can_modify_resources(): void
    {
        $admin = User::factory()->create();
        $equipment = Equipment::factory()->create();

        $this->actingAs($admin);

        $this->assertTrue(EquipmentResource::canCreate());
        $this->assertTrue(EquipmentResource::canEdit($equipment));
        $this->assertTrue(EquipmentResource::canDelete($equipment));
        $this->assertTrue(EquipmentResource::canDeleteAny());
        $this->assertTrue(Gate::forUser($admin)->allows('modify-data'));

        $this->get('/admin/equipment/create')->assertOk();
    }

    public function test_demo_user_can_see_records_but_not_create_or_import_actions(): void
    {
        $demo = User::factory()->demo()->create();
        $equipment = Equipment::factory()->create();

        $this->actingAs($demo);

        Livewire::test(ListEquipment::class)
            ->assertCanSeeTableRecords([$equipment])
            ->assertActionHidden('create')
            ->assertActionHidden('import');
    }
}
