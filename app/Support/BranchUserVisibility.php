<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class BranchUserVisibility
{
    /**
     * Users whose full branch assignment is visible to the acting user.
     *
     * @return Builder<User>
     */
    public function users(User $actor): Builder
    {
        $branchIds = $this->visibleBranchIds($actor);
        $query = User::query();

        if ($branchIds === null) {
            return $query;
        }

        if ($branchIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereHas('branches', fn ($branches) => $branches->whereIn('branches.id', $branchIds))
            ->whereDoesntHave('branches', fn ($branches) => $branches->whereNotIn('branches.id', $branchIds));
    }

    /**
     * @return array<int, int>|null Null means unrestricted access to all users.
     */
    private function visibleBranchIds(User $actor): ?array
    {
        $selectedBranchId = session('current_branch_id');
        $access = $actor->branchAccess();

        if ($selectedBranchId) {
            $branchId = (int) $selectedBranchId;

            return $access->canAccess($branchId) ? [$branchId] : [];
        }

        if ($access->isUnrestricted()) {
            return null;
        }

        return array_values(array_map('intval', $access->branchIds));
    }
}
