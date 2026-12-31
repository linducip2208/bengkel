<?php

namespace Tests\Feature;

use App\Http\Middleware\RequirePair;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Leave;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HrmWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            RequirePair::class,
            PreventRequestForgery::class,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_staff_can_clock_in_and_out_once_per_day(): void
    {
        $staff = $this->actAsSuperAdmin();

        Carbon::setTestNow('2026-12-28 08:15:00');

        $this->post(route('hrm.clock-in'), ['location' => 'Front desk'])
            ->assertRedirect();

        $attendance = Attendance::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame('08:15:00', $attendance->clock_in?->format('H:i:s'));
        $this->assertSame('present', $attendance->status);
        $this->assertSame('Front desk', $attendance->clock_in_location);

        Carbon::setTestNow('2026-12-28 18:20:00');

        $this->post(route('hrm.clock-out'))
            ->assertRedirect()
            ->assertSessionHas('success', 'Clock-out tercatat.');

        $this->assertSame('18:20:00', $attendance->fresh()->clock_out?->format('H:i:s'));

        $this->post(route('hrm.clock-in'))
            ->assertSessionHas('error', 'Sudah clock-in hari ini.');
    }

    public function test_clock_in_after_nine_is_marked_late(): void
    {
        $staff = $this->actAsSuperAdmin();
        Carbon::setTestNow('2026-12-28 09:01:00');

        $this->post(route('hrm.clock-in'))->assertRedirect();

        $attendance = Attendance::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame('2026-12-28', $attendance->date->toDateString());
        $this->assertSame('late', $attendance->status);
    }

    public function test_payroll_generation_counts_attendance_and_does_not_reopen_paid_salary(): void
    {
        $this->actAsSuperAdmin();
        $staff = User::factory()->create(['base_salary' => 150000]);

        Attendance::create([
            'user_id' => $staff->id,
            'date' => '2026-03-03',
            'status' => 'present',
        ]);
        Attendance::create([
            'user_id' => $staff->id,
            'date' => '2026-03-04',
            'status' => 'absent',
        ]);

        $payload = ['period_year' => 2026, 'period_month' => 3];

        $this->post(route('hrm.salary.generate'), $payload)
            ->assertRedirect();

        $salary = Salary::where('user_id', $staff->id)->where('period_year', 2026)->where('period_month', 3)->firstOrFail();
        $this->assertSame('draft', $salary->status);
        $this->assertSame(1, $salary->days_present);
        $this->assertSame(1, $salary->days_absent);
        $this->assertEquals(150000, (float) $salary->net_salary);

        Carbon::setTestNow('2026-03-31 16:00:00');
        $this->put(route('hrm.salary.mark-paid', $salary))->assertRedirect();
        $salary->refresh();
        $paidAt = $salary->paid_at?->toDateTimeString();

        $this->put(route('hrm.salary.mark-paid', $salary))
            ->assertRedirect()
            ->assertSessionHas('error', 'Gaji ini sudah ditandai dibayar.');

        $staff->update(['base_salary' => 250000]);

        $this->post(route('hrm.salary.generate'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success', 'Gaji diproses untuk 0 karyawan; 1 slip yang sudah dibayar dilewati.');

        $this->assertSame('paid', $salary->fresh()->status);
        $this->assertEquals(150000, (float) $salary->fresh()->base_salary);
        $this->assertSame($paidAt, $salary->fresh()->paid_at?->toDateTimeString());
    }

    public function test_salary_generation_batches_attendance_and_commission_aggregation_queries(): void
    {
        $this->actAsSuperAdmin();
        $staff = collect(range(1, 5))->map(fn (int $number) => User::factory()->create([
            'base_salary' => 100000,
            'name' => 'Payroll Batch '.$number,
        ]));

        foreach ($staff as $user) {
            Attendance::create([
                'user_id' => $user->id,
                'date' => '2026-03-03',
                'status' => 'present',
            ]);
            Attendance::create([
                'user_id' => $user->id,
                'date' => '2026-03-04',
                'status' => 'absent',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->post(route('hrm.salary.generate'), [
                'period_year' => 2026,
                'period_month' => 3,
            ])->assertRedirect();

            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $attendanceQueries = collect($queries)
            ->filter(fn (array $query) => str_contains(strtolower($query['query']), 'attendances'))
            ->count();
        $commissionQueries = collect($queries)
            ->filter(fn (array $query) => str_contains(strtolower($query['query']), 'service_technicians'))
            ->count();
        $salaryReadQueries = collect($queries)
            ->filter(fn (array $query) => preg_match('/^\s*select\b/i', $query['query']) === 1
                && str_contains(strtolower($query['query']), 'salaries'))
            ->count();

        $this->assertSame(1, $attendanceQueries);
        $this->assertSame(1, $commissionQueries);
        $this->assertSame(1, $salaryReadQueries);
        $this->assertDatabaseCount('salaries', 5);
    }

    public function test_leave_request_can_be_approved_and_records_approver(): void
    {
        $approver = $this->actAsSuperAdmin();
        $staff = User::factory()->create(['is_active' => true]);

        $this->post(route('hrm.leaves.store'), [
            'user_id' => $staff->id,
            'start_date' => '2026-12-30',
            'end_date' => '2026-12-31',
            'type' => 'cuti',
            'reason' => 'Keperluan keluarga',
        ])->assertRedirect();

        $leave = Leave::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame('pending', $leave->status);

        $this->post(route('hrm.leaves.approve', $leave))->assertRedirect();

        $this->assertDatabaseHas('leaves', [
            'id' => $leave->id,
            'status' => 'approved',
            'approved_by' => $approver->id,
        ]);

        $this->post(route('hrm.leaves.approve', $leave))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pengajuan cuti ini sudah diproses.');
    }

    public function test_overlapping_leave_requests_are_rejected(): void
    {
        $this->actAsSuperAdmin();
        $staff = User::factory()->create(['is_active' => true]);
        $payload = [
            'user_id' => $staff->id,
            'start_date' => '2026-12-30',
            'end_date' => '2027-01-02',
            'type' => 'cuti',
            'reason' => 'Keperluan keluarga',
        ];

        $this->post(route('hrm.leaves.store'), $payload)->assertRedirect();

        $this->from(route('hrm.leaves.index'))
            ->post(route('hrm.leaves.store'), array_merge($payload, [
                'start_date' => '2027-01-01',
                'end_date' => '2027-01-03',
            ]))
            ->assertRedirect(route('hrm.leaves.index'))
            ->assertSessionHasErrors('start_date');

        $this->assertSame(1, Leave::where('user_id', $staff->id)->count());
    }

    public function test_rejected_leave_cannot_be_approved_later(): void
    {
        $this->actAsSuperAdmin();
        $staff = User::factory()->create(['is_active' => true]);

        $this->post(route('hrm.leaves.store'), [
            'user_id' => $staff->id,
            'start_date' => '2026-12-30',
            'end_date' => '2026-12-30',
            'type' => 'sakit',
            'reason' => 'Tidak sehat',
        ])->assertRedirect();

        $leave = Leave::where('user_id', $staff->id)->firstOrFail();

        $this->post(route('hrm.leaves.reject', $leave), ['rejection_reason' => 'Mohon lampirkan surat dokter.'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Cuti ditolak.');

        $this->assertDatabaseHas('leaves', [
            'id' => $leave->id,
            'status' => 'rejected',
            'approved_by' => auth()->id(),
            'rejection_reason' => 'Mohon lampirkan surat dokter.',
        ]);

        $this->post(route('hrm.leaves.approve', $leave))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pengajuan cuti ini sudah diproses.');
    }

    public function test_user_without_payroll_permission_cannot_generate_salary(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        $this->post(route('hrm.salary.generate'), [
            'period_year' => 2026,
            'period_month' => 3,
        ])->assertForbidden();
    }

    public function test_salary_roster_generation_slips_and_payment_are_branch_scoped(): void
    {
        $branchA = $this->makeBranch('Salary A');
        $branchB = $this->makeBranch('Salary B');
        $staffA = User::factory()->create(['name' => 'Payroll Cabang A', 'base_salary' => 120000]);
        $staffB = User::factory()->create(['name' => 'Payroll Cabang B', 'base_salary' => 220000]);
        $staffAcrossBranches = User::factory()->create([
            'name' => 'Payroll Penugasan Multi Cabang',
            'base_salary' => 320000,
        ]);
        $staffA->branches()->sync([$branchA->id]);
        $staffB->branches()->sync([$branchB->id]);
        $staffAcrossBranches->branches()->sync([$branchA->id, $branchB->id]);
        $salaryA = $this->makeSalary($staffA, 2026, 3);
        $salaryB = $this->makeSalary($staffB, 2026, 3);
        $salaryAcrossBranches = $this->makeSalary($staffAcrossBranches, 2026, 3);
        $this->actAsBranchManager($branchA, 'salary_branch_manager');

        $this->get(route('hrm.attendance', ['month' => '2026-03']))
            ->assertOk()
            ->assertSee($staffA->name)
            ->assertDontSee($staffB->name)
            ->assertDontSee($staffAcrossBranches->name);

        $this->get(route('hrm.salary', ['year' => 2026, 'month' => 3]))
            ->assertOk()
            ->assertSee($staffA->name)
            ->assertDontSee($staffB->name)
            ->assertDontSee($staffAcrossBranches->name);

        $this->get(route('hrm.salary.slip', $salaryB))->assertNotFound();
        $this->put(route('hrm.salary.mark-paid', $salaryB))->assertNotFound();
        $this->get(route('hrm.salary.slip', $salaryAcrossBranches))->assertNotFound();
        $this->put(route('hrm.salary.mark-paid', $salaryAcrossBranches))->assertNotFound();

        $this->post(route('hrm.salary.generate'), [
            'period_year' => 2026,
            'period_month' => 4,
        ])->assertRedirect();

        $this->assertDatabaseHas('salaries', [
            'user_id' => $staffA->id,
            'period_year' => 2026,
            'period_month' => 4,
        ]);
        $this->assertDatabaseMissing('salaries', [
            'user_id' => $staffB->id,
            'period_year' => 2026,
            'period_month' => 4,
        ]);
        $this->assertDatabaseMissing('salaries', [
            'user_id' => $staffAcrossBranches->id,
            'period_year' => 2026,
            'period_month' => 4,
        ]);
        $this->assertSame('draft', $salaryB->fresh()->status);
        $this->assertSame('draft', $salaryAcrossBranches->fresh()->status);
        $this->assertSame('draft', $salaryA->fresh()->status);
    }

    public function test_leave_lists_and_actions_are_scoped_to_assigned_branches(): void
    {
        $branchA = $this->makeBranch('Leave A');
        $branchB = $this->makeBranch('Leave B');
        $staffA = User::factory()->create(['name' => 'Cuti Cabang A']);
        $staffB = User::factory()->create(['name' => 'Cuti Cabang B']);
        $staffAcrossBranches = User::factory()->create(['name' => 'Cuti Penugasan Multi Cabang']);
        $staffA->branches()->sync([$branchA->id]);
        $staffB->branches()->sync([$branchB->id]);
        $staffAcrossBranches->branches()->sync([$branchA->id, $branchB->id]);
        $leaveA = $this->makeLeave($staffA, 'Permintaan cabang A');
        $leaveB = $this->makeLeave($staffB, 'Permintaan rahasia cabang B');
        $leaveAcrossBranches = $this->makeLeave($staffAcrossBranches, 'Permintaan multi cabang');
        $this->actAsBranchManager($branchA, 'leave_branch_manager');

        $this->get(route('hrm.leaves.index'))
            ->assertOk()
            ->assertSee($staffA->name)
            ->assertSee('Permintaan cabang A')
            ->assertDontSee($staffB->name)
            ->assertDontSee('Permintaan rahasia cabang B')
            ->assertDontSee($staffAcrossBranches->name)
            ->assertDontSee('Permintaan multi cabang');

        $this->post(route('hrm.leaves.store'), [
            'user_id' => $staffB->id,
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-10',
            'type' => 'cuti',
            'reason' => 'Tidak boleh lintas cabang',
        ])->assertNotFound();

        $this->post(route('hrm.leaves.approve', $leaveB))->assertNotFound();
        $this->post(route('hrm.leaves.reject', $leaveB), ['rejection_reason' => 'No'])->assertNotFound();
        $this->delete(route('hrm.leaves.destroy', $leaveB))->assertNotFound();
        $this->post(route('hrm.leaves.approve', $leaveAcrossBranches))->assertNotFound();

        $this->assertSame('pending', $leaveA->fresh()->status);
        $this->assertSame('pending', $leaveB->fresh()->status);
        $this->assertSame('pending', $leaveAcrossBranches->fresh()->status);
    }

    private function actAsSuperAdmin(): User
    {
        $role = Role::findOrCreate('super_admin', 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function actAsBranchManager(Branch $branch, string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $role->givePermissionTo(collect(['commission.view', 'commission.mark_paid'])
            ->map(fn (string $permission) => Permission::findOrCreate($permission, 'web')));

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole($role);
        $manager->branches()->sync([$branch->id]);
        $this->actingAs($manager);

        return $manager;
    }

    private function makeBranch(string $suffix): Branch
    {
        return Branch::create([
            'name' => 'Cabang '.$suffix,
            'code' => strtoupper(substr(sha1($suffix.uniqid()), 0, 8)),
            'is_active' => true,
        ]);
    }

    private function makeSalary(User $user, int $year, int $month): Salary
    {
        return Salary::create([
            'user_id' => $user->id,
            'period_year' => $year,
            'period_month' => $month,
            'base_salary' => 100000,
            'net_salary' => 100000,
            'status' => 'draft',
        ]);
    }

    private function makeLeave(User $user, string $reason): Leave
    {
        return Leave::create([
            'user_id' => $user->id,
            'start_date' => '2027-01-05',
            'end_date' => '2027-01-05',
            'type' => 'cuti',
            'reason' => $reason,
            'status' => 'pending',
        ]);
    }
}
