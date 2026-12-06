<?php

namespace Tests\Feature;

use App\Http\Middleware\RequirePair;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\GatePass;
use App\Models\Income;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\IncomeService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regression for FINALIZATION fixes (Dec 2026):
 * 1. Profit-loss must not double-count COGS.
 * 2. Manual income must post a balanced journal.
 * 3. Gate pass with status=out must not be deletable.
 * 4. Portal change-password must verify current password.
 */
class FinalizationFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([RequirePair::class, PreventRequestForgery::class]);
    }

    private function actingAsRole(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        PermissionSeeder::grantProductionPermissions($user);
        if (! in_array($role, ['super_admin', 'admin'], true)) {
            $branch = Branch::create(['name' => 'Cabang Uji '.uniqid(), 'code' => 'T'.uniqid(), 'is_active' => true]);
            $user->branches()->sync([$branch->id]);
        }
        $this->actingAs($user);

        return $user;
    }

    public function test_profit_loss_query_excludes_cogs_from_expenses(): void
    {
        ChartOfAccount::firstOrCreate(['code' => '4000'], ['name' => 'Service Revenue', 'type' => 'income', 'is_active' => true]);
        ChartOfAccount::firstOrCreate(['code' => '5000'], ['name' => 'General Expense', 'type' => 'expense', 'is_active' => true]);
        ChartOfAccount::firstOrCreate(['code' => '5100'], ['name' => 'Cost of Goods Sold', 'type' => 'expense', 'is_active' => true]);

        // Same filters as ReportController::profitLoss / profitLossReportData.
        $expenseAccounts = ChartOfAccount::where('type', 'expense')->where('is_active', true)
            ->where(function ($q) {
                $q->where('code', '!=', '5100')->orWhereNull('code');
            })
            ->where(function ($q) {
                $q->where('name', 'not like', 'Cost of Goods Sold%')
                    ->where('name', 'not like', 'COGS%');
            })
            ->get();

        $this->assertTrue($expenseAccounts->contains('code', '5000'));
        $this->assertFalse($expenseAccounts->contains('code', '5100'));
    }

    public function test_manual_income_creates_balanced_journal(): void
    {
        $this->actingAsRole('admin');
        ChartOfAccount::firstOrCreate(['code' => '1000'], ['name' => 'Cash', 'type' => 'asset', 'is_active' => true]);
        ChartOfAccount::firstOrCreate(['code' => '4000'], ['name' => 'Service Revenue', 'type' => 'income', 'is_active' => true]);

        $income = app(IncomeService::class)->create([
            'amount' => 750000,
            'income_date' => now()->toDateString(),
            'label' => 'Jasa manual uji',
        ]);

        $entry = JournalEntry::where('reference_type', Income::class)
            ->where('reference_id', $income->id)
            ->where('entry_type', 'income')
            ->first();

        $this->assertNotNull($entry);
        $this->assertEqualsWithDelta(750000, $entry->lines->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(750000, $entry->lines->sum('credit'), 0.01);
    }

    public function test_gate_pass_out_cannot_be_deleted(): void
    {
        $user = $this->actingAsRole('super_admin');
        $customer = Customer::create(['name' => 'GP Uji', 'phone' => '0817000099']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'number_plate' => 'B9999ZZZ',
        ]);
        $pass = GatePass::create([
            'gate_pass_no' => 'GP/'.uniqid(),
            'vehicle_id' => $vehicle->id,
            'customer_id' => $customer->id,
            'entry_date' => now()->toDateString(),
            'status' => 'out',
            'exit_date' => now()->toDateString(),
            'created_by' => $user->id,
        ]);

        $this->delete(route('gate-passes.destroy', $pass))->assertStatus(409);
        $this->assertDatabaseHas('gate_passes', ['id' => $pass->id]);
    }

    public function test_portal_change_password_requires_current_password(): void
    {
        $customer = Customer::create(['name' => 'Portal Uji', 'phone' => '0817000077']);
        $customer->update(['portal_password' => Hash::make('lama-aman-123')]);

        // Without current_password -> validation error.
        $this->withSession(['customer_id' => $customer->id])
            ->post(route('customer.change-password'), ['new_password' => 'baru-aman-123'])
            ->assertSessionHasErrors('current_password');

        // Wrong current_password -> rejected.
        $this->withSession(['customer_id' => $customer->id])
            ->post(route('customer.change-password'), [
                'current_password' => 'salah',
                'new_password' => 'baru-aman-123',
            ])
            ->assertSessionHasErrors('current_password');

        // Correct current_password -> success.
        $this->withSession(['customer_id' => $customer->id])
            ->post(route('customer.change-password'), [
                'current_password' => 'lama-aman-123',
                'new_password' => 'baru-aman-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertTrue(Hash::check('baru-aman-123', $customer->fresh()->portal_password));
    }
}
