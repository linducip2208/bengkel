<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    // ===== USER MANAGEMENT =====
    public function userIndex(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $roles = $this->assignableRoles($actor);
        $assignableRoleNames = $roles->pluck('name')->all();
        $query = User::with('roles', 'branches');
        if (! $actor->hasRole('super_admin', 'web')) {
            $query->whereHas('roles', fn ($roleQuery) => $roleQuery->whereIn('roles.name', $assignableRoleNames));
        }
        if (! $actor->hasUnrestrictedBranchAccess()) {
            $branchIds = $actor->branchAccess()->branchIds;
            $query->whereHas('branches', fn ($branchQuery) => $branchQuery->whereIn('branches.id', $branchIds))
                ->whereDoesntHave('branches', fn ($branchQuery) => $branchQuery->whereNotIn('branches.id', $branchIds));
        }
        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$request->search}%")->orWhere('email', 'like', "%{$request->search}%"));
        }
        $users = $query->latest()->paginate(20)->withQueryString();
        $branchQuery = Branch::where('is_active', true);
        if (! $actor->hasUnrestrictedBranchAccess()) {
            $branchQuery->whereIn('id', $actor->branchAccess()->branchIds);
        }
        $branches = $branchQuery->orderBy('name')->get();
        $canManageSalary = $actor->hasWebPermission('commission.mark_paid');

        return view('users.index', compact('users', 'roles', 'branches', 'canManageSalary'));
    }

    public function userStore(Request $request)
    {

        $this->authorize('users.manage');
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $assignableRoleNames = $this->assignableRoles($actor)->pluck('name')->all();
        $canManageSalary = $actor->hasWebPermission('commission.mark_paid');
        $rules = [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')],
            'password' => 'required|string|min:8',
            'role' => ['required', Rule::in($assignableRoleNames)],
            'is_active' => 'nullable|boolean',
            'branch_ids' => 'nullable|array',
            'branch_ids.*' => ['integer', $this->assignableBranchRule($actor)],
        ];
        if ($canManageSalary) {
            $rules['base_salary'] = 'sometimes|nullable|numeric|min:0|max:999999999999.99';
        }
        $validated = $request->validate($rules);

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_active' => $request->boolean('is_active', true),
        ];
        if ($canManageSalary && isset($validated['base_salary'])) {
            $attributes['base_salary'] = $validated['base_salary'];
        }
        $user = User::create($attributes);
        $user->assignRole($validated['role']);
        // Zero branch assignment = no branch access (fail-closed), never global.
        // Unrestricted roles (super_admin/admin) ignore assignments server-side.
        $user->branches()->sync($validated['branch_ids'] ?? []);
        ActivityLog::record('user.create', $user, "Create user {$user->email} with role {$validated['role']}");

        return back()->with('success', "User {$user->name} dibuat.");
    }

    public function userUpdate(Request $request, User $user)
    {

        $this->authorize('users.manage');
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        abort_unless($this->canManageUser($actor, $user), 404);
        $assignableRoleNames = $this->assignableRoles($actor)->pluck('name')->all();
        $canManageSalary = $actor->hasWebPermission('commission.mark_paid');
        $rules = [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => ['required', Rule::in($assignableRoleNames)],
            'is_active' => 'nullable|boolean',
            'branch_ids' => 'nullable|array',
            'branch_ids.*' => ['integer', $this->assignableBranchRule($actor)],
        ];
        if ($canManageSalary) {
            $rules['base_salary'] = 'sometimes|nullable|numeric|min:0|max:999999999999.99';
        }
        $validated = $request->validate($rules);
        $data = ['name' => $validated['name'], 'email' => $validated['email'], 'is_active' => $request->boolean('is_active', true)];
        if ($canManageSalary && isset($validated['base_salary'])) {
            $data['base_salary'] = $validated['base_salary'];
        }
        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }
        $user->update($data);
        $user->syncRoles([$validated['role']]);
        if (array_key_exists('branch_ids', $validated)) {
            $user->branches()->sync($validated['branch_ids'] ?? []);
        }
        // Token lama user nonaktif harus langsung mati — Sanctum tidak
        // mengecek is_active per-request, jadi tanpa ini token curian
        // tetap bisa dipakai setelah akun dinonaktifkan.
        if ($request->boolean('is_active', true) === false) {
            $user->tokens()->delete();
        }
        ActivityLog::record('user.update', $user, "Update user {$user->email} role={$validated['role']}");

        return back()->with('success', 'User diperbarui.');
    }

    public function userDestroy(User $user)
    {

        $this->authorize('users.manage');
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        abort_unless($this->canManageUser($actor, $user), 404);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak bisa hapus diri sendiri.');
        }
        if ($user->hasRole('super_admin', 'web') && User::withRole('super_admin')->count() <= 1) {
            return back()->with('error', 'Minimal harus ada 1 super_admin.');
        }
        ActivityLog::record('user.delete', $user, "Delete user {$user->email}");
        $user->delete();

        return back()->with('success', 'User dihapus.');
    }

    /**
     * @return Collection<int, Role>
     */
    private function assignableRoles(User $actor)
    {
        $actorPermissions = $actor->getAllPermissions()->pluck('name');

        return Role::query()
            ->with('permissions')
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get()
            ->filter(function (Role $role) use ($actor, $actorPermissions): bool {
                if (in_array($role->name, ['admin', 'super_admin'], true)) {
                    return $actor->hasRole('super_admin', 'web');
                }

                if ($actor->hasWebPermission('role.edit')) {
                    return true;
                }

                return $role->permissions->pluck('name')->diff($actorPermissions)->isEmpty();
            })
            ->values();
    }

    private function canManageUser(User $actor, User $target): bool
    {
        if (! $actor->hasRole('super_admin', 'web')) {
            $assignableRoleNames = $this->assignableRoles($actor)->pluck('name')->all();
            if (! $target->roles()->whereIn('roles.name', $assignableRoleNames)->exists()) {
                return false;
            }
        }

        if ($actor->hasUnrestrictedBranchAccess()) {
            return true;
        }

        $branchIds = $actor->branchAccess()->branchIds;

        return $target->branches()->whereIn('branches.id', $branchIds)->exists()
            && ! $target->branches()->whereNotIn('branches.id', $branchIds)->exists();
    }

    private function assignableBranchRule(User $actor): Exists
    {
        $rule = Rule::exists('branches', 'id')->where('is_active', true);

        if (! $actor->hasUnrestrictedBranchAccess()) {
            $rule->whereIn('id', $actor->branchAccess()->branchIds);
        }

        return $rule;
    }

    // ===== ROLE MANAGEMENT =====
    public function roleIndex()
    {
        $roles = Role::with('permissions')->withCount('users')->orderBy('name')->get();
        $permissions = Permission::orderBy('name')->get()->groupBy(fn ($p) => explode('.', $p->name)[0]);

        return view('users.roles', compact('roles', 'permissions'));
    }

    public function roleStore(Request $request)
    {

        $this->authorize('roles.manage');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')],
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,name',
        ]);
        $role = Role::create(['name' => $validated['name'], 'guard_name' => 'web']);
        if (! empty($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }
        ActivityLog::record('role.create', $role, "Create role {$role->name}");

        return back()->with('success', "Role {$role->name} dibuat.");
    }

    public function roleUpdate(Request $request, Role $role)
    {

        $this->authorize('roles.manage');
        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,name',
        ]);
        $role->syncPermissions($validated['permissions'] ?? []);
        ActivityLog::record('role.update', $role, "Update permissions for role {$role->name}");

        return back()->with('success', "Permission untuk role {$role->name} diperbarui.");
    }

    public function roleDestroy(Role $role)
    {

        $this->authorize('roles.manage');
        if (in_array($role->name, ['super_admin', 'admin'])) {
            return back()->with('error', 'Role sistem tidak bisa dihapus.');
        }
        if ($role->users()->count() > 0) {
            return back()->with('error', "Role {$role->name} masih dipakai user, tidak bisa dihapus.");
        }
        ActivityLog::record('role.delete', $role, "Delete role {$role->name}");
        $role->delete();

        return back()->with('success', 'Role dihapus.');
    }

    public function apiTokens()
    {
        return view('users.api-tokens');
    }

    public function createToken(Request $request)
    {

        $this->authorize('users.manage');
        $request->validate(['name' => 'required|string|max:255']);
        $token = auth()->user()->createToken($request->name);

        return back()->with('plain_text_token', $token->plainTextToken)->with('success', 'Token berhasil dibuat.');
    }

    public function revokeToken($tokenId)
    {

        $this->authorize('users.manage');
        $token = auth()->user()->tokens()->findOrFail($tokenId);
        $token->delete();

        return back()->with('success', 'Token direvoke.');
    }
}
