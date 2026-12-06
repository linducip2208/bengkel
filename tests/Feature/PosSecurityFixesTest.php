<?php

namespace Tests\Feature;

use App\Http\Middleware\RequirePair;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductUnit;
use App\Models\StockRecord;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * POS security fixes (Dec 2026):
 * - recall() must be owner-only (was readable by any pos.view user).
 * - checkout idempotency pre-check must be scoped to the session branch.
 */
class PosSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([RequirePair::class, PreventRequestForgery::class]);
    }

    private function makeKasir(?Branch $branch = null): User
    {
        Role::findOrCreate('kasir', 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('kasir');
        PermissionSeeder::grantProductionPermissions($user);
        $branch ??= Branch::create(['name' => 'Cabang '.uniqid(), 'code' => 'T'.uniqid(), 'is_active' => true]);
        $user->branches()->sync([$branch->id]);

        return $user;
    }

    private function makeProduct(Branch $branch, string $suffix): array
    {
        $type = ProductType::create(['type' => 'Sparepart '.$suffix, 'slug' => 'sparepart-'.strtolower($suffix), 'is_active' => true]);
        $unit = ProductUnit::create(['name' => 'Pcs', 'abbreviation' => 'pcs', 'is_active' => true]);
        $product = Product::create([
            'product_no' => 'P-'.$suffix,
            'code' => 'PRD-'.$suffix,
            'name' => 'Produk '.$suffix,
            'product_type_id' => $type->id,
            'unit_id' => $unit->id,
            'price' => 50000,
            'cost_price' => 40000,
            'branch_id' => $branch->id,
        ]);
        StockRecord::create(['product_id' => $product->id, 'quantity' => 10, 'minimum_stock' => 1, 'branch_id' => $branch->id]);
        $method = PaymentMethod::firstOrCreate(['slug' => 'cash'], ['payment' => 'Cash', 'is_active' => true]);

        return [$product, $method];
    }

    public function test_recall_other_users_held_is_forbidden(): void
    {
        $a = $this->makeKasir();
        $b = $this->makeKasir();
        [$product] = $this->makeProduct(Branch::first(), 'HLD');

        $this->actingAs($a);
        $holdId = $this->postJson('/pos/hold', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50000]],
        ])->assertOk()->json('held_id');

        // Owner can recall.
        $this->actingAs($a)->getJson("/pos/held/{$holdId}")->assertOk();

        // Another cashier must not read it.
        $this->actingAs($b)->getJson("/pos/held/{$holdId}")->assertForbidden();
        $this->assertDatabaseHas('held_pos_transactions', ['id' => $holdId]);
    }

    public function test_idempotency_key_does_not_replay_other_branch_invoice(): void
    {
        $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'TA'.uniqid(), 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'TB'.uniqid(), 'is_active' => true]);
        $custA = Customer::create(['name' => 'Cust A', 'phone' => '0817000201', 'branch_id' => $branchA->id]);

        $foreign = Invoice::create([
            'invoice_number' => 'INV-FRG-'.uniqid(),
            'customer_id' => $custA->id,
            'payment_status' => 2,
            'total_amount' => 50000,
            'grand_total' => 50000,
            'paid_amount' => 50000,
            'amount_received' => 50000,
            'invoice_date' => now()->toDateString(),
            'invoice_type' => 'pos',
            'branch_id' => $branchA->id,
            'idempotency_key' => 'KEY-SHARED-123',
        ]);

        $kasirB = $this->makeKasir($branchB);
        [$productB, $methodB] = $this->makeProduct($branchB, 'BRB');

        $this->actingAs($kasirB);
        $this->withSession(['current_branch_id' => $branchB->id])
            ->post('/pos/open', ['opening_balance' => 0])
            ->assertRedirect(route('pos.terminal'));
        $session = PosSession::withoutGlobalScopes()->where('user_id', $kasirB->id)->firstOrFail();

        $response = $this->withSession(['current_branch_id' => $branchB->id])
            ->post('/pos/checkout', [
                'session_id' => $session->id,
                'items' => [['product_id' => $productB->id, 'quantity' => 1]],
                'discount' => 0,
                'payments' => [['method_id' => $methodB->id, 'amount' => 50000]],
                'idempotency_key' => 'KEY-SHARED-123',
            ]);

        $response->assertRedirect();
        $mine = Invoice::withoutGlobalScopes()
            ->where('branch_id', $branchB->id)
            ->where('idempotency_key', 'KEY-SHARED-123')
            ->firstOrFail();
        $this->assertNotSame($foreign->id, $mine->id);
        $this->assertStringContainsString((string) $mine->id, $response->headers->get('Location'));
    }
}
