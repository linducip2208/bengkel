<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Budget;
use App\Models\PettyCash;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class FinanceOperationsTest extends WorkshopFlowTestCase
{
    public function test_budgets_are_scoped_to_assigned_branches_for_reads_and_writes(): void
    {
        $branchA = $this->makeBranch('Budget A');
        $branchB = $this->makeBranch('Budget B');
        $budgetA = Budget::create([
            'branch_id' => $branchA->id,
            'category' => 'revenue',
            'period' => '2026-03',
            'amount' => '100000.25',
            'notes' => 'Anggaran cabang yang diizinkan',
        ]);
        $budgetB = Budget::create([
            'branch_id' => $branchB->id,
            'category' => 'revenue',
            'period' => '2026-03',
            'amount' => '200000.25',
            'notes' => 'Anggaran rahasia cabang lain',
        ]);
        Budget::create([
            'branch_id' => null,
            'category' => 'expense',
            'period' => '2026-03',
            'amount' => '300000.25',
            'notes' => 'Anggaran global',
        ]);
        $viewer = $this->restrictedUser('budget_branch_manager', [
            'master-data.view',
            'master-data.create',
            'master-data.edit',
        ], $branchA);

        $this->actingAs($viewer)
            ->get(route('budgets.index', ['period' => '2026-03']))
            ->assertOk()
            ->assertSee($branchA->name)
            ->assertDontSee($branchB->name)
            ->assertDontSee('Anggaran global');

        $this->get(route('budgets.create'))
            ->assertOk()
            ->assertSee($branchA->name)
            ->assertDontSee($branchB->name)
            ->assertDontSee('Semua Cabang');

        $payload = [
            'category' => 'revenue',
            'period' => '2026-04',
            'amount' => '12500.75',
            'notes' => 'Budget baru cabang A',
        ];

        $this->from(route('budgets.create'))
            ->post(route('budgets.store'), $payload + ['branch_id' => $branchB->id])
            ->assertRedirect(route('budgets.create'))
            ->assertSessionHasErrors('branch_id');

        $this->from(route('budgets.create'))
            ->post(route('budgets.store'), $payload + ['branch_id' => ''])
            ->assertRedirect(route('budgets.create'))
            ->assertSessionHasErrors('branch_id');

        $this->post(route('budgets.store'), array_merge($payload, [
            'branch_id' => $branchA->id,
            'period' => '2026-13',
        ]))->assertSessionHasErrors('period');

        $this->post(route('budgets.store'), $payload + ['branch_id' => $branchA->id])
            ->assertRedirect(route('budgets.index', ['period' => '2026-04']))
            ->assertSessionHas('success', 'Budget berhasil ditambahkan.');

        $this->assertDatabaseHas('budgets', [
            'branch_id' => $branchA->id,
            'period' => '2026-04',
            'amount' => '12500.75',
            'notes' => 'Budget baru cabang A',
        ]);

        $this->put(route('budgets.update', $budgetA), [
            'branch_id' => $branchA->id,
            'category' => 'revenue',
            'period' => '2026-03',
            'amount' => '101000.99',
            'notes' => 'Anggaran cabang A diperbarui',
        ])->assertRedirect(route('budgets.index', ['period' => '2026-03']));

        $this->get(route('budgets.edit', $budgetB))->assertNotFound();
        $this->assertDatabaseHas('budgets', ['id' => $budgetA->id, 'amount' => '101000.99']);
    }

    public function test_duplicate_global_budgets_are_rejected_and_global_budgets_need_unrestricted_access(): void
    {
        $payload = [
            'branch_id' => '',
            'category' => 'expense',
            'period' => '2026-05',
            'amount' => '50000.00',
            'notes' => 'Budget global',
        ];

        $this->post(route('budgets.store'), $payload)
            ->assertRedirect(route('budgets.index', ['period' => '2026-05']))
            ->assertSessionHas('success');

        $this->from(route('budgets.create'))
            ->post(route('budgets.store'), $payload)
            ->assertRedirect(route('budgets.create'))
            ->assertSessionHasErrors('period');

        $branch = $this->makeBranch('Budget Session');
        $this->withSession(['current_branch_id' => $branch->id])
            ->get(route('budgets.create'))
            ->assertOk()
            ->assertDontSee('Semua Cabang')
            ->assertSee($branch->name);

        $this->from(route('budgets.create'))
            ->post(route('budgets.store'), $payload)
            ->assertRedirect(route('budgets.create'))
            ->assertSessionHasErrors('branch_id');
    }

    public function test_petty_cash_replenishment_is_stored_in_the_current_branch_and_other_branches_are_hidden(): void
    {
        $branchA = $this->makeBranch('Cash A');
        $branchB = $this->makeBranch('Cash B');
        PettyCash::create([
            'branch_id' => $branchA->id,
            'date' => '2026-03-10',
            'type' => 'in',
            'amount' => '1000.25',
            'description' => 'Kas cabang yang diizinkan',
        ]);
        $otherTransaction = PettyCash::create([
            'branch_id' => $branchB->id,
            'date' => '2026-03-11',
            'type' => 'out',
            'amount' => '200.25',
            'description' => 'Kas rahasia cabang lain',
        ]);
        PettyCash::create([
            'branch_id' => null,
            'date' => '2026-03-12',
            'type' => 'in',
            'amount' => '300.25',
            'description' => 'Kas global',
        ]);
        $viewer = $this->restrictedUser('petty_cash_branch_operator', [
            'petty-cash.view',
            'petty-cash.create',
            'petty-cash.delete',
        ], $branchA);

        $this->actingAs($viewer)
            ->get(route('petty-cash.index'))
            ->assertOk()
            ->assertSee('Kas cabang yang diizinkan')
            ->assertDontSee('Kas rahasia cabang lain')
            ->assertDontSee('Kas global');

        $this->post(route('petty-cash.store'), [
            'date' => '2026-03-13',
            'type' => 'replenish',
            'amount' => '500.75',
            'description' => 'Top-up kas cabang A',
            'reference' => 'TOPUP-A',
        ])->assertRedirect()
            ->assertSessionHas('success', 'Transaksi kas kecil tercatat.');

        $this->assertDatabaseHas('petty_cash_transactions', [
            'branch_id' => $branchA->id,
            'type' => 'replenish',
            'amount' => '500.75',
            'description' => 'Top-up kas cabang A',
            'reference' => 'TOPUP-A',
        ]);

        $this->delete(route('petty-cash.destroy', $otherTransaction))->assertNotFound();
        $this->assertDatabaseHas('petty_cash_transactions', ['id' => $otherTransaction->id]);
    }

    public function test_petty_cash_rejects_invalid_filters_amount_precision_and_oversized_reference(): void
    {
        $this->get(route('petty-cash.index', [
            'type' => 'transfer',
            'date_from' => '2026-03-15',
            'date_to' => '2026-03-14',
        ]))->assertSessionHasErrors(['type', 'date_to']);

        $this->from(route('petty-cash.index'))
            ->post(route('petty-cash.store'), [
                'date' => '2026-03-15',
                'type' => 'in',
                'amount' => '100.999',
                'description' => 'Nominal dengan pecahan berlebih',
                'reference' => str_repeat('R', 51),
            ])
            ->assertRedirect(route('petty-cash.index'))
            ->assertSessionHasErrors(['amount', 'reference']);

        $this->assertDatabaseCount('petty_cash_transactions', 0);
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
