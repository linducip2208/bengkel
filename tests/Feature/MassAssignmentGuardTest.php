<?php

namespace Tests\Feature;

use App\Http\Middleware\RequirePair;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mass-assignment guard: extra client fields (branch_id, loyalty,
 * portal_password, totals) must be ignored by validated() allowlists.
 */
class MassAssignmentGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([RequirePair::class, PreventRequestForgery::class]);
    }

    public function test_customer_store_ignores_spoofed_privileged_fields(): void
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        PermissionSeeder::grantProductionPermissions($user);
        $this->actingAs($user);

        $evilBranch = Branch::create(['name' => 'Cabang Jahat', 'code' => 'EVIL'.uniqid(), 'is_active' => true]);

        $this->post(route('customers.store'), [
            'name' => 'Korban Mass Assign',
            'phone' => '0817000100',
            'branch_id' => $evilBranch->id,
            'loyalty_points' => 999999,
            'portal_password' => 'hacked',
            'membership_tier' => 'platinum',
        ])->assertRedirect(route('customers.index'));

        $customer = Customer::where('phone', '+62817000100')->firstOrFail();
        $this->assertNotSame($evilBranch->id, (int) $customer->branch_id);
        $this->assertNull($customer->portal_password);
        $this->assertSame(0, (int) ($customer->loyalty_points ?? 0));
    }
}
