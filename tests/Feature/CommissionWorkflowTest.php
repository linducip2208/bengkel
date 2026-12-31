<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Service;
use App\Models\ServiceTechnician;
use App\Models\User;
use App\Services\ServiceService;
use App\Services\SettingsService;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CommissionWorkflowTest extends WorkshopFlowTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_technician_job_timer_is_idempotent_and_requires_a_start(): void
    {
        $service = $this->makeService(['done_status' => 0]);
        $assignment = $this->makeAssignment($service);

        $this->post(route('service-technicians.finish', $assignment))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pekerjaan belum dimulai.');

        Carbon::setTestNow('2026-12-28 09:00:00');
        $this->post(route('service-technicians.start', $assignment))
            ->assertRedirect()
            ->assertSessionHas('success', 'Timer teknisi dimulai.');

        $startedAt = $assignment->fresh()->started_at;
        $this->assertSame('09:00:00', $startedAt?->format('H:i:s'));

        $this->post(route('service-technicians.start', $assignment))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pekerjaan teknisi ini sudah dimulai.');

        Carbon::setTestNow('2026-12-28 10:30:00');
        $this->post(route('service-technicians.finish', $assignment))
            ->assertRedirect()
            ->assertSessionHas('success', 'Timer teknisi dihentikan.');

        $finishedAt = $assignment->fresh()->finished_at;
        $this->assertSame('10:30:00', $finishedAt?->format('H:i:s'));

        $this->post(route('service-technicians.finish', $assignment))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pekerjaan teknisi ini sudah selesai.');
    }

    public function test_commissions_can_only_be_paid_after_service_completion(): void
    {
        Carbon::setTestNow('2026-12-28 15:00:00');
        $completedService = $this->makeService(['done_status' => 2]);
        $completedAssignment = $this->makeAssignment($completedService, 27500);

        $this->put(route('commissions.markPaid', $completedAssignment), ['notes' => 'Transfer bank'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Komisi ditandai sudah dibayar.');

        $paidAt = $completedAssignment->fresh()->paid_at?->toDateTimeString();
        $this->assertDatabaseHas('service_technicians', [
            'id' => $completedAssignment->id,
            'paid_by' => $this->user->id,
            'notes' => 'Transfer bank',
        ]);

        $this->put(route('commissions.markPaid', $completedAssignment))
            ->assertRedirect()
            ->assertSessionHas('error', 'Komisi ini sudah dibayar.');
        $this->assertSame($paidAt, $completedAssignment->fresh()->paid_at?->toDateTimeString());

        $unfinishedService = $this->makeService(['done_status' => 0]);
        $unfinishedAssignment = $this->makeAssignment($unfinishedService, 15000);

        $this->put(route('commissions.markPaid', $unfinishedAssignment))
            ->assertRedirect()
            ->assertSessionHas('error', 'Komisi hanya dapat dibayar setelah service selesai.');

        $this->assertNull($unfinishedAssignment->fresh()->paid_at);
    }

    public function test_batch_payment_skips_unfinished_services(): void
    {
        $completed = $this->makeAssignment($this->makeService(['done_status' => 2]), 10000);
        $unfinished = $this->makeAssignment($this->makeService(['done_status' => 1]), 20000);

        $this->post(route('commissions.markPaidBatch'), [
            'ids' => [$completed->id, $unfinished->id],
        ])
            ->assertRedirect()
            ->assertSessionHas('success', '1 komisi ditandai sudah dibayar.');

        $this->assertNotNull($completed->fresh()->paid_at);
        $this->assertNull($unfinished->fresh()->paid_at);
    }

    public function test_commission_report_respects_branch_access(): void
    {
        $branchA = $this->makeBranch('Commission A');
        $branchB = $this->makeBranch('Commission B');
        $serviceA = $this->makeService([
            'branch_id' => $branchA->id,
            'done_status' => 2,
            'service_date' => '2026-03-10',
        ]);
        $serviceB = $this->makeService([
            'branch_id' => $branchB->id,
            'done_status' => 2,
            'service_date' => '2026-03-11',
        ]);
        $techA = User::factory()->create(['name' => 'Teknisi Cabang A']);
        $techB = User::factory()->create(['name' => 'Teknisi Cabang B']);
        $this->makeAssignment($serviceA, 10000, $techA);
        $this->makeAssignment($serviceB, 25000, $techB);
        $viewer = $this->restrictedUser('commission_branch_reporter', ['commission.report'], $branchA);

        $this->actingAs($viewer)
            ->get(route('commissions.report', [
                'date_from' => '2026-03-01',
                'date_to' => '2026-03-31',
            ]))
            ->assertOk()
            ->assertSee('Teknisi Cabang A')
            ->assertDontSee('Teknisi Cabang B');
    }

    public function test_technician_actions_cannot_target_another_branch_service(): void
    {
        $branchA = $this->makeBranch('Timer A');
        $branchB = $this->makeBranch('Timer B');
        $service = $this->makeService([
            'branch_id' => $branchB->id,
            'done_status' => 2,
        ]);
        $assignment = $this->makeAssignment($service, 30000);
        $viewer = $this->restrictedUser('commission_branch_technician', [
            'work-tasks.start',
            'commission.mark_paid',
        ], $branchA);

        $this->actingAs($viewer)
            ->post(route('service-technicians.start', $assignment))
            ->assertNotFound();

        $this->put(route('commissions.markPaid', $assignment))
            ->assertNotFound();

        $this->assertNull($assignment->fresh()->started_at);
        $this->assertNull($assignment->fresh()->paid_at);
    }

    public function test_calculate_commissions_splits_the_configured_percentage_evenly(): void
    {
        app(SettingsService::class)->set('commission_default_pct', '12.5');
        $service = $this->makeService(['charge' => 120000]);
        $firstTechnician = User::factory()->create();
        $secondTechnician = User::factory()->create();
        $firstAssignment = $this->makeAssignment($service, null, $firstTechnician);
        $secondAssignment = $this->makeAssignment($service, null, $secondTechnician);

        app(ServiceService::class)->calculateCommissions($service, [$firstTechnician->id, $secondTechnician->id]);

        $this->assertSame('7500.00', $firstAssignment->fresh()->commission_amt);
        $this->assertSame('7500.00', $secondAssignment->fresh()->commission_amt);
        $this->assertSame('12.50', $firstAssignment->fresh()->commission_pct);
    }

    private function makeAssignment(Service $service, ?float $commission = null, ?User $technician = null): ServiceTechnician
    {
        $technician ??= User::factory()->create(['is_active' => true]);

        return ServiceTechnician::create([
            'service_id' => $service->id,
            'user_id' => $technician->id,
            'commission_amt' => $commission,
        ]);
    }

    private function makeBranch(string $suffix): Branch
    {
        return Branch::create([
            'name' => 'Cabang '.$suffix,
            'code' => strtoupper(substr(sha1($suffix.uniqid()), 0, 8)),
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function restrictedUser(string $roleName, array $permissions, Branch $branch): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $role->givePermissionTo(collect($permissions)
            ->map(fn (string $permission) => Permission::findOrCreate($permission, 'web')));

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $user->branches()->sync([$branch->id]);

        return $user;
    }
}
