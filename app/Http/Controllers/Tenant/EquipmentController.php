<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:50',
        ]);

        $query = Equipment::orderBy('name');
        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }
        if (! empty($validated['category'])) {
            $query->where('category', $validated['category']);
        }
        $equipment = $query->paginate(15)->withQueryString();
        $categories = ['Lift/Hoist', 'Diagnostic Tool', 'Hand Tool', 'Air Tool', 'Compressor', 'Welding', 'Tire', 'Other'];

        return view('equipment.index', compact('equipment', 'categories'));
    }

    public function create()
    {
        $branches = $this->availableBranches();
        $categories = ['Lift/Hoist', 'Diagnostic Tool', 'Hand Tool', 'Air Tool', 'Compressor', 'Welding', 'Tire', 'Other'];

        return view('equipment.create', compact('branches', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'nullable|string|max:30|unique:equipment,code',
            'category' => 'required|string|max:50',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,in_use,maintenance,broken',
            'next_maintenance_date' => 'nullable|date',
            'maintenance_interval_days' => 'nullable|integer|min:1',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'notes' => 'nullable|string',
        ]);

        Equipment::create($validated);

        return redirect()->route('equipment.index')
            ->with('success', 'Peralatan berhasil ditambahkan.');
    }

    public function show(Equipment $equipment)
    {
        $equipment->load([
            'maintenanceLogs' => fn ($query) => $query
                ->orderByDesc('maintenance_date')
                ->orderByDesc('id'),
        ]);

        return view('equipment.show', compact('equipment'));
    }

    public function storeMaintenanceLog(Request $request, Equipment $equipment): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_date' => 'required|date|before_or_equal:today',
            'performed_by' => 'nullable|string|max:100',
            'cost' => 'nullable|numeric|min:0|max:999999999999.99',
            'description' => 'required|string|max:10000',
        ]);

        $equipment->maintenanceLogs()->create($validated);

        return back()->with('success', 'Catatan maintenance berhasil disimpan.');
    }

    public function edit(Equipment $equipment)
    {
        $branches = $this->availableBranches($equipment->branch_id);
        $categories = ['Lift/Hoist', 'Diagnostic Tool', 'Hand Tool', 'Air Tool', 'Compressor', 'Welding', 'Tire', 'Other'];

        return view('equipment.edit', compact('equipment', 'branches', 'categories'));
    }

    public function update(Request $request, Equipment $equipment)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => ['nullable', 'string', 'max:30', Rule::unique('equipment', 'code')->ignore($equipment->id)],
            'category' => 'required|string|max:50',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,in_use,maintenance,broken',
            'next_maintenance_date' => 'nullable|date',
            'maintenance_interval_days' => 'nullable|integer|min:1',
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(function ($query) use ($equipment) {
                    $query->where('is_active', true);

                    if ($equipment->branch_id !== null) {
                        $query->orWhere('id', $equipment->branch_id);
                    }
                }),
            ],
            'notes' => 'nullable|string',
        ]);

        $equipment->update($validated);

        return redirect()->route('equipment.index')
            ->with('success', 'Peralatan berhasil diperbarui.');
    }

    public function destroy(Equipment $equipment)
    {
        $equipment->delete();

        return redirect()->route('equipment.index')
            ->with('success', 'Peralatan berhasil dihapus.');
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
