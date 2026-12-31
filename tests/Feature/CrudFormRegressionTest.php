<?php

namespace Tests\Feature;

use App\Http\Middleware\RequirePair;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regresi untuk field form yang diam-diam terbuang dan modal tanpa
 * feedback: kota/kode-pos customer, deskripsi kendaraan, kunci error
 * yang salah, dan modal tambah user yang tidak terbuka ulang.
 */
class CrudFormRegressionTest extends TestCase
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

    private function actingAsRole(string $role, array $permissions = []): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $models = [];
        foreach ($permissions as $permission) {
            $models[] = Permission::findOrCreate($permission, 'web');
        }
        if ($models) {
            $user->givePermissionTo($models);
        }
        if (! in_array($role, ['super_admin', 'admin'], true)) {
            $branch = Branch::create(['name' => 'Cabang Uji '.uniqid(), 'code' => 'T'.uniqid(), 'is_active' => true]);
            $user->branches()->sync([$branch->id]);
        }
        $this->actingAs($user);

        return $user;
    }

    public function test_customer_city_and_postal_code_are_persisted(): void
    {
        $this->actingAsRole('custom_cs', ['customer.create', 'customer.view']);

        $this->post(route('customers.store'), [
            'name' => 'Pelanggan Kota',
            'phone' => '0812000001',
            'address' => 'Jl. Merdeka 1',
            'city' => 'Semarang',
            'postal_code' => '50123',
        ])->assertRedirect();

        $this->assertDatabaseHas('customers', [
            'phone' => '+62812000001',
            'city' => 'Semarang',
            'postal_code' => '50123',
        ]);
    }

    public function test_vehicle_description_is_persisted(): void
    {
        $this->actingAsRole('custom_kendaraan', ['vehicle.create', 'vehicle.view']);
        $customer = Customer::create(['name' => 'Pemilik', 'phone' => '0812000002']);

        $this->post(route('vehicles.store'), [
            'customer_id' => $customer->id,
            'number_plate' => 'H 1234 XYZ',
            'description' => 'Lecet pintu kiri',
        ])->assertRedirect();

        $this->assertDatabaseHas('vehicles', [
            'number_plate' => 'H 1234 XYZ',
            'description' => 'Lecet pintu kiri',
        ]);
    }

    public function test_vehicle_duplicate_plate_reports_number_plate_key(): void
    {
        $this->actingAsRole('custom_kendaraan2', ['vehicle.create', 'vehicle.view']);
        $customer = Customer::create(['name' => 'Pemilik 2', 'phone' => '0812000003']);
        $customer->vehicles()->create(['number_plate' => 'H 9999 ZZ']);

        $this->post(route('vehicles.store'), [
            'customer_id' => $customer->id,
            'number_plate' => 'H 9999 ZZ',
        ])->assertSessionHasErrors('number_plate');
    }

    public function test_user_store_failure_keeps_input_for_add_modal(): void
    {
        Role::findOrCreate('kasir', 'web');
        $this->actingAsRole('custom_hrd', ['user.create', 'user.edit']);
        User::factory()->create(['email' => 'sudah.ada@bengkel.test']);

        $response = $this->post(route('users.store'), [
            '_form' => 'add-user',
            'name' => 'Calon User',
            'email' => 'sudah.ada@bengkel.test',
            'password' => 'secret123',
            'role' => 'kasir',
        ]);

        $response->assertSessionHasErrors('email');
        $response->assertSessionHasInput('_form', 'add-user');
        $response->assertSessionHasInput('name', 'Calon User');
    }

    public function test_user_store_ignores_privileged_fields(): void
    {
        Role::findOrCreate('kasir', 'web');
        $this->actingAsRole('custom_hrd2', ['user.create', 'user.edit']);

        $this->post(route('users.store'), [
            'name' => 'User Biasa',
            'email' => 'biasa@bengkel.test',
            'password' => 'secret123',
            'role' => 'kasir',
            'base_salary' => 99999999,
            'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect();

        $user = User::where('email', 'biasa@bengkel.test')->firstOrFail();
        $this->assertNotSame(99999999.0, (float) $user->base_salary);
        $this->assertNull($user->email_verified_at);
    }

    public function test_payroll_permission_is_required_to_set_a_users_base_salary(): void
    {
        Role::findOrCreate('kasir', 'web');
        $manager = $this->actingAsRole('payroll_user_manager', [
            'user.create',
            'user.edit',
            'user.view',
            'commission.mark_paid',
        ]);

        $this->post(route('users.store'), [
            'name' => 'Mekanik Payroll',
            'email' => 'mekanik.payroll@bengkel.test',
            'password' => 'secret123',
            'role' => 'kasir',
            'branch_ids' => [$manager->branches()->value('branches.id')],
            'base_salary' => 425000,
        ])->assertRedirect();

        $user = User::where('email', 'mekanik.payroll@bengkel.test')->firstOrFail();
        $this->assertSame('425000.00', $user->base_salary);

        $this->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'kasir',
            'base_salary' => 475000,
        ])->assertRedirect();

        $this->assertSame('475000.00', $user->fresh()->base_salary);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('Gaji Pokok Bulanan (Rp)');
    }

    public function test_user_without_payroll_permission_cannot_change_existing_base_salary(): void
    {
        Role::findOrCreate('kasir', 'web');
        $user = User::factory()->create([
            'is_active' => true,
            'base_salary' => 400000,
        ]);
        $user->assignRole(Role::findOrCreate('kasir', 'web'));
        $manager = $this->actingAsRole('ordinary_user_manager', ['user.edit']);
        $user->branches()->sync($manager->branches()->pluck('branches.id')->all());

        $this->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'kasir',
            'base_salary' => 99999999,
        ])->assertRedirect();

        $this->assertSame('400000.00', $user->fresh()->base_salary);
    }

    public function test_restricted_user_manager_cannot_assign_another_branch_or_system_role(): void
    {
        Role::findOrCreate('kasir', 'web');
        Role::findOrCreate('super_admin', 'web');
        $manager = $this->actingAsRole('limited_user_manager', ['user.create', 'user.edit']);
        $otherBranch = Branch::create([
            'name' => 'Cabang Tidak Terjangkau',
            'code' => 'OUT'.uniqid(),
            'is_active' => true,
        ]);
        $payload = [
            'name' => 'User Cabang Terbatas',
            'email' => 'terbatas@bengkel.test',
            'password' => 'secret123',
            'branch_ids' => [$otherBranch->id],
        ];

        $this->post(route('users.store'), $payload + ['role' => 'kasir'])
            ->assertSessionHasErrors('branch_ids.0');

        $this->post(route('users.store'), $payload + [
            'role' => 'super_admin',
            'branch_ids' => [$manager->branches()->value('branches.id')],
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'terbatas@bengkel.test']);
    }

    public function test_restricted_user_manager_cannot_view_or_edit_users_from_other_branches(): void
    {
        Role::findOrCreate('kasir', 'web');
        $otherBranch = Branch::create([
            'name' => 'Cabang User Tertutup',
            'code' => 'HID'.uniqid(),
            'is_active' => true,
        ]);
        $target = User::factory()->create([
            'name' => 'Rahasia Cabang Lain',
            'email' => 'rahasia.cabang@bengkel.test',
            'is_active' => true,
        ]);
        $target->assignRole('kasir');
        $target->branches()->sync([$otherBranch->id]);
        $this->actingAsRole('limited_user_viewer', ['user.view', 'user.edit']);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertDontSee('Rahasia Cabang Lain')
            ->assertDontSee('rahasia.cabang@bengkel.test');

        $this->put(route('users.update', $target), [
            'name' => 'Diubah dari Cabang Lain',
            'email' => $target->email,
            'role' => 'kasir',
        ])->assertNotFound();

        $this->assertSame('Rahasia Cabang Lain', $target->fresh()->name);
    }

    public function test_customer_store_ignores_privileged_fields(): void
    {
        $this->actingAsRole('custom_cs2', ['customer.create', 'customer.view']);

        $this->post(route('customers.store'), [
            'name' => 'Pelanggan Biasa',
            'phone' => '0812000009',
            'loyalty_points' => 999999,
            'membership_tier' => 'platinum',
            'portal_password' => 'rahasia123',
        ])->assertRedirect();

        $customer = Customer::where('phone', '+62812000009')->firstOrFail();
        $this->assertSame(0, (int) $customer->loyalty_points);
        $this->assertSame('bronze', $customer->membership_tier);
        $this->assertNull($customer->portal_password);
    }
}
