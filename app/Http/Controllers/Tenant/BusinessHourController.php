<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BusinessHour;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessHourController extends Controller
{
    public function create(Request $request)
    {
        $branches = $this->availableBranches();
        $selectedBranchId = $request->get('branch_id');

        return view('business-hours.create', compact('branches', 'selectedBranchId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
        ]);
        $validated = array_merge($validated, $this->validateHours($request));

        $created = DB::transaction(function () use ($validated) {
            $branch = Branch::query()->lockForUpdate()->findOrFail($validated['branch_id']);
            if (! $branch->is_active) {
                return false;
            }

            $exists = BusinessHour::query()
                ->where('branch_id', $validated['branch_id'])
                ->where('day_of_week', $validated['day_of_week'])
                ->exists();
            if ($exists) {
                return false;
            }

            BusinessHour::create($validated);

            return true;
        });

        if (! $created) {
            return back()->withInput()->with('error', 'Jam operasional untuk hari tersebut sudah ada. Edit yang sudah ada.');
        }

        return redirect()->route('branches.show', $validated['branch_id'])->with('success', 'Jam operasional ditambahkan.');
    }

    public function edit(BusinessHour $businessHour)
    {
        $branches = $this->availableBranches($businessHour->branch_id);

        return view('business-hours.edit', compact('businessHour', 'branches'));
    }

    public function update(Request $request, BusinessHour $businessHour)
    {
        $validated = $this->validateHours($request);

        $updated = DB::transaction(function () use ($businessHour, $validated) {
            Branch::query()->lockForUpdate()->findOrFail($businessHour->branch_id);
            $lockedBusinessHour = BusinessHour::query()->lockForUpdate()->findOrFail($businessHour->id);

            $duplicateExists = BusinessHour::query()
                ->where('branch_id', $lockedBusinessHour->branch_id)
                ->where('day_of_week', $validated['day_of_week'])
                ->where('id', '!=', $lockedBusinessHour->id)
                ->exists();
            if ($duplicateExists) {
                return false;
            }

            $lockedBusinessHour->update($validated);

            return true;
        });

        if (! $updated) {
            return back()->withInput()->with('error', 'Jam operasional untuk hari tersebut sudah ada. Edit yang sudah ada.');
        }

        return redirect()->route('branches.show', $businessHour->branch_id)->with('success', 'Jam operasional diperbarui.');
    }

    public function destroy(BusinessHour $businessHour)
    {
        $branchId = DB::transaction(function () use ($businessHour) {
            Branch::query()->lockForUpdate()->findOrFail($businessHour->branch_id);
            $lockedBusinessHour = BusinessHour::query()->lockForUpdate()->findOrFail($businessHour->id);
            $lockedBusinessHour->delete();

            return $lockedBusinessHour->branch_id;
        });

        return redirect()->route('branches.show', $branchId)->with('success', 'Jam operasional dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateHours(Request $request): array
    {
        $closed = $request->boolean('is_closed');
        $validated = $request->validate([
            'day_of_week' => 'required|integer|between:0,6',
            'open_time' => [$closed ? 'nullable' : 'required', 'date_format:H:i'],
            'close_time' => array_filter([
                $closed ? 'nullable' : 'required',
                'date_format:H:i',
                $closed ? null : 'after:open_time',
            ]),
            'is_closed' => 'nullable|boolean',
        ]);

        $validated['is_closed'] = $closed;
        if ($closed) {
            $validated['open_time'] = null;
            $validated['close_time'] = null;
        }

        return $validated;
    }

    private function availableBranches(?int $includeBranchId = null)
    {
        $query = Branch::query()->where(function ($branches) use ($includeBranchId) {
            $branches->where('is_active', true);

            if ($includeBranchId !== null) {
                $branches->orWhereKey($includeBranchId);
            }
        });
        $user = auth()->user();

        if ($user && ! $user->hasUnrestrictedBranchAccess()) {
            $query->whereIn('id', $user->branchAccess()->branchIds);
        }

        return $query->orderBy('name')->get();
    }
}
