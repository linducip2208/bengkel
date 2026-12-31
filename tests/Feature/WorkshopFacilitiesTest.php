<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Equipment;
use App\Models\User;
use App\Models\Washbay;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;

class WorkshopFacilitiesTest extends WorkshopFlowTestCase
{
    public function test_washbay_occupy_and_release_follow_the_available_state(): void
    {
        $branch = $this->makeBranch('Washbay');
        $service = $this->makeService(['branch_id' => $branch->id, 'done_status' => 0]);
        $washbay = $this->makeWashbay($branch, 'available');

        $this->post(route('washbays.occupy', $washbay), ['service_id' => $service->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('in_use', $washbay->fresh()->status);
        $this->assertSame($service->id, $washbay->fresh()->current_service_id);

        $this->post(route('washbays.release', $washbay))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('available', $washbay->fresh()->status);
        $this->assertNull($washbay->fresh()->current_service_id);
    }

    public function test_maintenance_washbay_cannot_be_occupied_or_released(): void
    {
        $branch = $this->makeBranch('Washbay Maintenance');
        $service = $this->makeService(['branch_id' => $branch->id, 'done_status' => 0]);
        $washbay = $this->makeWashbay($branch, 'maintenance');

        $this->post(route('washbays.occupy', $washbay), ['service_id' => $service->id])
            ->assertRedirect()
            ->assertSessionHas('error', 'Washbay tidak tersedia untuk digunakan.');

        $this->post(route('washbays.release', $washbay))
            ->assertRedirect()
            ->assertSessionHas('error', 'Washbay tidak sedang dipakai.');

        $this->assertSame('maintenance', $washbay->fresh()->status);
        $this->assertNull($washbay->fresh()->current_service_id);
    }

    public function test_washbay_only_accepts_active_services_from_its_own_branch(): void
    {
        $branchA = $this->makeBranch('Washbay A');
        $branchB = $this->makeBranch('Washbay B');
        $washbay = $this->makeWashbay($branchA, 'available');
        $foreignService = $this->makeService(['branch_id' => $branchB->id, 'done_status' => 0]);

        $this->from(route('washbays.index'))
            ->post(route('washbays.occupy', $washbay), ['service_id' => $foreignService->id])
            ->assertRedirect(route('washbays.index'))
            ->assertSessionHasErrors('service_id');

        $completedService = $this->makeService(['branch_id' => $branchA->id, 'done_status' => 2]);
        $this->from(route('washbays.index'))
            ->post(route('washbays.occupy', $washbay), ['service_id' => $completedService->id])
            ->assertRedirect(route('washbays.index'))
            ->assertSessionHasErrors('service_id');

        $this->assertSame('available', $washbay->fresh()->status);
    }

    public function test_washbay_requires_a_branch_and_cannot_be_deleted_while_occupied(): void
    {
        $this->from(route('washbays.create'))
            ->post(route('washbays.store'), ['name' => 'Bay Without Branch', 'status' => 'available'])
            ->assertRedirect(route('washbays.create'))
            ->assertSessionHasErrors('branch_id');

        $branch = $this->makeBranch('Washbay Delete');
        $washbay = $this->makeWashbay($branch, 'in_use');

        $this->delete(route('washbays.destroy', $washbay))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('washbays', ['id' => $washbay->id, 'status' => 'in_use']);
    }

    public function test_occupied_washbay_cannot_be_reassigned_without_releasing_it_first(): void
    {
        $branch = $this->makeBranch('Washbay Reassignment');
        $currentService = $this->makeService(['branch_id' => $branch->id, 'done_status' => 0]);
        $otherService = $this->makeService(['branch_id' => $branch->id, 'done_status' => 0]);
        $washbay = $this->makeWashbay($branch, 'in_use');
        $washbay->update(['current_service_id' => $currentService->id]);

        $this->put(route('washbays.update', $washbay), [
            'name' => $washbay->name,
            'branch_id' => $branch->id,
            'status' => 'in_use',
            'current_service_id' => $otherService->id,
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Kosongkan washbay sebelum mengganti cabang, status, atau service.');

        $this->assertDatabaseHas('washbays', [
            'id' => $washbay->id,
            'status' => 'in_use',
            'current_service_id' => $currentService->id,
        ]);
    }

    public function test_occupied_washbay_can_be_edited_without_changing_its_assignment(): void
    {
        $branch = $this->makeBranch('Washbay Rename');
        $service = $this->makeService([
            'branch_id' => $branch->id,
            'done_status' => 2,
        ]);
        $washbay = $this->makeWashbay($branch, 'in_use');
        $washbay->update(['current_service_id' => $service->id]);

        $this->get(route('washbays.edit', $washbay))
            ->assertOk()
            ->assertSee($service->job_no);

        $this->put(route('washbays.update', $washbay), [
            'name' => 'Bay Sedang Dipakai',
            'branch_id' => $branch->id,
            'status' => 'in_use',
            'current_service_id' => $service->id,
        ])
            ->assertRedirect(route('washbays.index'))
            ->assertSessionHas('success', 'Washbay diperbarui.');

        $this->assertDatabaseHas('washbays', [
            'id' => $washbay->id,
            'name' => 'Bay Sedang Dipakai',
            'status' => 'in_use',
            'current_service_id' => $service->id,
        ]);
    }

    public function test_washbay_on_inactive_branch_can_be_edited_without_moving_it(): void
    {
        $branch = $this->makeBranch('Inactive Washbay');
        $washbay = $this->makeWashbay($branch, 'available');
        $branch->update(['is_active' => false]);

        $this->put(route('washbays.update', $washbay), [
            'name' => 'Bay Cabang Tutup',
            'branch_id' => $branch->id,
            'status' => 'available',
        ])
            ->assertRedirect(route('washbays.index'))
            ->assertSessionHas('success', 'Washbay diperbarui.');

        $this->assertDatabaseHas('washbays', [
            'id' => $washbay->id,
            'name' => 'Bay Cabang Tutup',
            'branch_id' => $branch->id,
        ]);
    }

    public function test_equipment_on_inactive_branch_can_be_edited_without_moving_it(): void
    {
        $branch = $this->makeBranch('Inactive Equipment');
        $equipment = $this->makeEquipment(['branch_id' => $branch->id]);
        $branch->update(['is_active' => false]);

        $this->put(route('equipment.update', $equipment), [
            'name' => 'Lift Cabang Tutup',
            'code' => $equipment->code,
            'category' => $equipment->category,
            'purchase_date' => null,
            'purchase_price' => null,
            'status' => 'available',
            'next_maintenance_date' => null,
            'maintenance_interval_days' => null,
            'branch_id' => $branch->id,
            'notes' => null,
        ])
            ->assertRedirect(route('equipment.index'))
            ->assertSessionHas('success', 'Peralatan berhasil diperbarui.');

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'name' => 'Lift Cabang Tutup',
            'branch_id' => $branch->id,
        ]);
    }

    public function test_washbay_routes_respect_branch_isolation(): void
    {
        $branchA = $this->makeBranch('Scoped A');
        $branchB = $this->makeBranch('Scoped B');
        $otherBranchWashbay = $this->makeWashbay($branchB, 'available');

        $viewerRole = SpatieRole::findOrCreate('washbay_branch_viewer', 'web');
        $viewerRole->givePermissionTo(SpatiePermission::findOrCreate('washbay.view', 'web'));
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->assignRole($viewerRole);
        $viewer->branches()->sync([$branchA->id]);

        $this->actingAs($viewer)
            ->get(route('washbays.edit', $otherBranchWashbay))
            ->assertNotFound();

        $this->assertSame(0, Washbay::count());
    }

    public function test_equipment_search_and_category_filters_are_combined(): void
    {
        $matching = $this->makeEquipment([
            'name' => 'Lift Diagnostic North',
            'code' => 'LIFT-DIA-01',
            'category' => 'Diagnostic Tool',
        ]);
        $wrongCategory = $this->makeEquipment([
            'name' => 'Lift Hand Tool South',
            'code' => 'HAND-02',
            'category' => 'Hand Tool',
        ]);

        $this->get(route('equipment.index', ['search' => 'Lift', 'category' => 'Diagnostic Tool']))
            ->assertOk()
            ->assertSee($matching->name)
            ->assertDontSee($wrongCategory->name);
    }

    public function test_equipment_input_limits_match_database_column_sizes(): void
    {
        $this->from(route('equipment.create'))
            ->post(route('equipment.store'), [
                'name' => str_repeat('N', 151),
                'code' => str_repeat('C', 31),
                'category' => str_repeat('K', 51),
                'status' => 'available',
            ])
            ->assertRedirect(route('equipment.create'))
            ->assertSessionHasErrors(['name', 'code', 'category']);

        $this->assertSame(0, Equipment::count());
    }

    public function test_equipment_detail_displays_maintenance_history(): void
    {
        $equipment = $this->makeEquipment();

        $this->get(route('equipment.show', $equipment))
            ->assertOk()
            ->assertSee('Simpan Catatan Maintenance');

        $this->post(route('equipment.maintenance-logs.store', $equipment), [
            'maintenance_date' => now()->subDay()->toDateString(),
            'performed_by' => 'Teknisi',
            'cost' => 125000,
            'description' => 'Penggantian belt dan pemeriksaan rutin',
        ])->assertRedirect()
            ->assertSessionHas('success', 'Catatan maintenance berhasil disimpan.');

        $this->assertDatabaseHas('equipment_maintenance_logs', [
            'equipment_id' => $equipment->id,
            'performed_by' => 'Teknisi',
            'cost' => 125000,
            'description' => 'Penggantian belt dan pemeriksaan rutin',
        ]);

        $this->get(route('equipment.show', $equipment))
            ->assertOk()
            ->assertSee('Penggantian belt dan pemeriksaan rutin');
    }

    private function makeBranch(string $suffix): Branch
    {
        return Branch::create([
            'name' => 'Cabang '.$suffix,
            'code' => strtoupper(substr(sha1($suffix.uniqid()), 0, 8)),
            'is_active' => true,
        ]);
    }

    private function makeWashbay(Branch $branch, string $status): Washbay
    {
        return Washbay::create([
            'name' => 'Bay '.$status.' '.uniqid(),
            'branch_id' => $branch->id,
            'status' => $status,
        ]);
    }

    private function makeEquipment(array $overrides = []): Equipment
    {
        return Equipment::create(array_merge([
            'name' => 'Alat Bengkel '.uniqid(),
            'code' => 'EQ-'.strtoupper(substr(sha1(uniqid()), 0, 8)),
            'category' => 'Hand Tool',
            'status' => 'available',
        ], $overrides));
    }
}
