<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BusinessHour;
use App\Models\Holiday;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class BranchOperationsTest extends WorkshopFlowTestCase
{
    public function test_closed_business_hours_can_be_saved_without_open_or_close_times(): void
    {
        $branch = $this->makeBranch('Closed Hours');

        $this->post(route('business-hours.store'), [
            'branch_id' => $branch->id,
            'day_of_week' => 0,
            'is_closed' => 1,
        ])
            ->assertRedirect(route('branches.show', $branch))
            ->assertSessionHas('success', 'Jam operasional ditambahkan.');

        $this->assertDatabaseHas('business_hours', [
            'branch_id' => $branch->id,
            'day_of_week' => 0,
            'open_time' => null,
            'close_time' => null,
            'is_closed' => 1,
        ]);
    }

    public function test_open_hours_reject_invalid_times_and_duplicate_days_on_create_or_update(): void
    {
        $branch = $this->makeBranch('Hours Validation');
        $sunday = $this->makeBusinessHour($branch, 0, '08:00', '17:00');
        $monday = $this->makeBusinessHour($branch, 1, '08:00', '17:00');

        $this->from(route('branches.show', $branch))
            ->post(route('business-hours.store'), [
                'branch_id' => $branch->id,
                'day_of_week' => 2,
                'open_time' => '17:00',
                'close_time' => '08:00',
            ])
            ->assertRedirect(route('branches.show', $branch))
            ->assertSessionHasErrors('close_time');

        $this->from(route('branches.show', $branch))
            ->post(route('business-hours.store'), [
                'branch_id' => $branch->id,
                'day_of_week' => 0,
                'open_time' => '09:00',
                'close_time' => '18:00',
            ])
            ->assertRedirect(route('branches.show', $branch))
            ->assertSessionHas('error', 'Jam operasional untuk hari tersebut sudah ada. Edit yang sudah ada.');

        $this->from(route('business-hours.edit', $monday))
            ->put(route('business-hours.update', $monday), [
                'day_of_week' => 0,
                'open_time' => '09:00',
                'close_time' => '18:00',
            ])
            ->assertRedirect(route('business-hours.edit', $monday))
            ->assertSessionHas('error', 'Jam operasional untuk hari tersebut sudah ada. Edit yang sudah ada.');

        $this->assertSame(2, BusinessHour::where('branch_id', $branch->id)->count());
        $this->assertSame(0, $sunday->fresh()->day_of_week);
        $this->assertSame(1, $monday->fresh()->day_of_week);
    }

    public function test_business_hour_endpoints_are_scoped_to_assigned_branches(): void
    {
        $branchA = $this->makeBranch('Hours A');
        $branchB = $this->makeBranch('Hours B');
        $otherBranchHours = $this->makeBusinessHour($branchB, 2, '08:00', '17:00');
        $viewer = $this->restrictedUser('branch_hours_viewer', ['branch.edit', 'branch.create'], $branchA);

        $this->actingAs($viewer)
            ->get(route('business-hours.edit', $otherBranchHours))
            ->assertNotFound();

        $this->post(route('business-hours.store'), [
            'branch_id' => $branchB->id,
            'day_of_week' => 3,
            'open_time' => '08:00',
            'close_time' => '17:00',
        ])->assertForbidden();

        $this->assertSame(0, BusinessHour::count());
        $this->assertDatabaseCount('business_hours', 1);
    }

    public function test_holiday_can_be_global_or_branch_specific_for_an_administrator(): void
    {
        $branch = $this->makeBranch('Holiday');

        $this->post(route('holidays.store'), [
            'name' => 'Libur Nasional',
            'date' => '2027-01-01',
            'is_recurring' => 1,
        ])->assertRedirect(route('holidays.index'));

        $this->post(route('holidays.store'), [
            'branch_id' => $branch->id,
            'name' => 'Libur Cabang',
            'date' => '2027-02-01',
        ])->assertRedirect(route('branches.show', $branch));

        $this->assertDatabaseHas('holidays', [
            'name' => 'Libur Nasional',
            'branch_id' => null,
            'is_recurring' => 1,
        ]);
        $this->assertDatabaseHas('holidays', [
            'name' => 'Libur Cabang',
            'branch_id' => $branch->id,
            'is_recurring' => 0,
        ]);
    }

    public function test_restricted_users_only_see_their_branch_holidays_and_cannot_create_global_holidays(): void
    {
        $branchA = $this->makeBranch('Holiday A');
        $branchB = $this->makeBranch('Holiday B');
        Holiday::create([
            'branch_id' => $branchA->id,
            'name' => 'Libur A',
            'date' => '2027-03-01',
            'is_recurring' => false,
        ]);
        Holiday::create([
            'branch_id' => $branchB->id,
            'name' => 'Libur B',
            'date' => '2027-03-02',
            'is_recurring' => false,
        ]);
        Holiday::create([
            'branch_id' => null,
            'name' => 'Libur Global',
            'date' => '2027-03-03',
            'is_recurring' => false,
        ]);
        $viewer = $this->restrictedUser('holiday_branch_viewer', [
            'holiday.view',
            'holiday.create',
            'holiday.edit',
        ], $branchA);

        $this->actingAs($viewer)
            ->get(route('holidays.index'))
            ->assertOk()
            ->assertSee('Libur A')
            ->assertDontSee('Libur B')
            ->assertDontSee('Libur Global');

        $this->get(route('holidays.create'))
            ->assertOk()
            ->assertSee($branchA->name)
            ->assertDontSee($branchB->name)
            ->assertDontSee('Semua Cabang');

        $this->from(route('holidays.create'))
            ->post(route('holidays.store'), [
                'name' => 'Libur Tak Terikat',
                'date' => '2027-03-04',
            ])
            ->assertRedirect(route('holidays.create'))
            ->assertSessionHasErrors('branch_id');

        $this->post(route('holidays.store'), [
            'branch_id' => $branchB->id,
            'name' => 'Libur Cabang Lain',
            'date' => '2027-03-05',
        ])->assertForbidden();

        $this->assertSame(1, Holiday::count());
        $this->assertDatabaseCount('holidays', 3);
    }

    public function test_holiday_on_inactive_branch_can_be_updated_without_moving_it(): void
    {
        $branch = $this->makeBranch('Inactive Holiday');
        $holiday = Holiday::create([
            'branch_id' => $branch->id,
            'name' => 'Libur Lama',
            'date' => '2027-04-01',
            'is_recurring' => false,
        ]);
        $branch->update(['is_active' => false]);

        $this->put(route('holidays.update', $holiday), [
            'branch_id' => $branch->id,
            'name' => 'Libur Diperbarui',
            'date' => '2027-04-02',
        ])
            ->assertRedirect(route('holidays.index'))
            ->assertSessionHas('success', 'Hari libur diperbarui.');

        $this->assertDatabaseHas('holidays', [
            'id' => $holiday->id,
            'branch_id' => $branch->id,
            'name' => 'Libur Diperbarui',
        ]);
        $this->assertSame('2027-04-02', $holiday->fresh()->date->toDateString());
    }

    private function makeBranch(string $suffix): Branch
    {
        return Branch::create([
            'name' => 'Cabang '.$suffix,
            'code' => strtoupper(substr(sha1($suffix.uniqid()), 0, 8)),
            'is_active' => true,
        ]);
    }

    private function makeBusinessHour(Branch $branch, int $day, string $open, string $close): BusinessHour
    {
        return BusinessHour::create([
            'branch_id' => $branch->id,
            'day_of_week' => $day,
            'open_time' => $open,
            'close_time' => $close,
            'is_closed' => false,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function restrictedUser(string $roleName, array $permissions, Branch $branch): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $permissionModels = collect($permissions)
            ->map(fn (string $permission) => Permission::findOrCreate($permission, 'web'));
        $role->givePermissionTo($permissionModels);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $user->branches()->sync([$branch->id]);

        return $user;
    }
}
