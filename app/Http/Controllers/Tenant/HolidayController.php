<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'year' => 'nullable|integer|between:1900,2100',
        ]);

        $query = Holiday::with('branch');
        if (! empty($validated['branch_id'])) {
            $query->where('branch_id', $validated['branch_id']);
        }
        if (! empty($validated['year'])) {
            $query->whereYear('date', $validated['year']);
        }
        $holidays = $query->orderBy('date', 'desc')->paginate(20)->withQueryString();
        $branches = $this->availableBranches();

        return view('holidays.index', compact('holidays', 'branches'));
    }

    public function create(Request $request)
    {
        $branches = $this->availableBranches();
        $selectedBranchId = $request->get('branch_id');
        $canSetGlobalHoliday = auth()->user()->hasUnrestrictedBranchAccess();

        return view('holidays.create', compact('branches', 'selectedBranchId', 'canSetGlobalHoliday'));
    }

    public function store(Request $request)
    {
        $canSetGlobalHoliday = $request->user()->hasUnrestrictedBranchAccess();
        $validated = $request->validate([
            'branch_id' => [
                $canSetGlobalHoliday ? 'nullable' : 'required',
                'integer',
                Rule::exists('branches', 'id')->where('is_active', true),
            ],
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'is_recurring' => 'nullable|boolean',
        ]);

        Holiday::create([
            'branch_id' => $validated['branch_id'] ?? null,
            'name' => $validated['name'],
            'date' => $validated['date'],
            'is_recurring' => $request->boolean('is_recurring'),
        ]);

        if (! empty($validated['branch_id'])) {
            return redirect()->route('branches.show', $validated['branch_id'])->with('success', 'Hari libur ditambahkan.');
        }

        return redirect()->route('holidays.index')->with('success', 'Hari libur ditambahkan.');
    }

    public function edit(Holiday $holiday)
    {
        $branches = $this->availableBranches($holiday->branch_id);
        $canSetGlobalHoliday = auth()->user()->hasUnrestrictedBranchAccess();

        return view('holidays.edit', compact('holiday', 'branches', 'canSetGlobalHoliday'));
    }

    public function update(Request $request, Holiday $holiday)
    {
        $canSetGlobalHoliday = $request->user()->hasUnrestrictedBranchAccess();
        $validated = $request->validate([
            'branch_id' => [
                $canSetGlobalHoliday ? 'nullable' : 'required',
                'integer',
                Rule::exists('branches', 'id')->where(function ($query) use ($holiday) {
                    $query->where('is_active', true);

                    if ($holiday->branch_id !== null) {
                        $query->orWhere('id', $holiday->branch_id);
                    }
                }),
            ],
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'is_recurring' => 'nullable|boolean',
        ]);

        $holiday->update([
            'branch_id' => $validated['branch_id'] ?? null,
            'name' => $validated['name'],
            'date' => $validated['date'],
            'is_recurring' => $request->boolean('is_recurring'),
        ]);

        return redirect()->route('holidays.index')->with('success', 'Hari libur diperbarui.');
    }

    public function destroy(Holiday $holiday)
    {
        $holiday->delete();

        return redirect()->route('holidays.index')->with('success', 'Hari libur dihapus.');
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
