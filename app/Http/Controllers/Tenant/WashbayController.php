<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Washbay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

class WashbayController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'status' => ['nullable', 'in:available,in_use,maintenance'],
        ]);

        $query = Washbay::with(['branch', 'currentService.customer', 'currentService.vehicle']);
        if (! empty($validated['branch_id'])) {
            $query->where('branch_id', $validated['branch_id']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        $washbays = $query->orderBy('branch_id')->orderBy('name')->get();
        $branches = $this->availableBranches();

        return view('washbays.index', compact('washbays', 'branches'));
    }

    public function create(Request $request)
    {
        $branches = $this->availableBranches();
        $selectedBranchId = $request->get('branch_id');

        return view('washbays.create', compact('branches', 'selectedBranchId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'status' => 'required|in:available,maintenance',
        ]);

        Washbay::create($validated);

        return redirect()->route('branches.show', $validated['branch_id'])->with('success', 'Washbay ditambahkan.');
    }

    public function edit(Washbay $washbay)
    {
        $branches = $this->availableBranches($washbay->branch_id);
        $activeServices = Service::where('branch_id', $washbay->branch_id)
            ->where(function ($query) use ($washbay) {
                $query->whereIn('done_status', [0, 1]);

                if ($washbay->current_service_id !== null) {
                    $query->orWhereKey($washbay->current_service_id);
                }
            })
            ->with(['customer', 'vehicle'])
            ->when(
                $washbay->current_service_id !== null,
                fn ($query) => $query->orderByRaw('CASE WHEN services.id = ? THEN 0 ELSE 1 END', [$washbay->current_service_id]),
            )
            ->latest()
            ->limit(50)
            ->get();

        return view('washbays.edit', compact('washbay', 'branches', 'activeServices'));
    }

    public function update(Request $request, Washbay $washbay)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(function ($query) use ($washbay) {
                    $query->where('is_active', true)
                        ->orWhere('id', $washbay->branch_id);
                }),
            ],
            'status' => 'required|in:available,in_use,maintenance',
            'current_service_id' => [
                'nullable',
                'required_if:status,in_use',
                'integer',
                $this->updateServiceRule($washbay, (int) $request->input('branch_id')),
            ],
        ]);

        $failure = DB::transaction(function () use ($washbay, $validated) {
            $lockedWashbay = Washbay::query()->lockForUpdate()->findOrFail($washbay->id);
            $branchId = (int) $validated['branch_id'];
            $serviceId = isset($validated['current_service_id'])
                ? (int) $validated['current_service_id']
                : null;

            if ($lockedWashbay->status === 'in_use') {
                if (
                    $validated['status'] !== 'in_use'
                    || $branchId !== (int) $lockedWashbay->branch_id
                    || $serviceId !== (int) $lockedWashbay->current_service_id
                ) {
                    return 'Kosongkan washbay sebelum mengganti cabang, status, atau service.';
                }
            } elseif ($validated['status'] === 'in_use') {
                if ($lockedWashbay->status !== 'available') {
                    return 'Washbay harus tersedia sebelum digunakan.';
                }

                $service = Service::query()
                    ->whereKey($serviceId)
                    ->where('branch_id', $branchId)
                    ->whereIn('done_status', [0, 1])
                    ->lockForUpdate()
                    ->first();

                if (! $service) {
                    throw ValidationException::withMessages([
                        'current_service_id' => 'Pilih service aktif dari cabang washbay ini.',
                    ]);
                }

                $this->ensureServiceIsNotAssigned((int) $service->id, $lockedWashbay->id);
                $validated['current_service_id'] = $service->id;
            } else {
                $validated['current_service_id'] = null;
            }

            $lockedWashbay->update($validated);

            return null;
        });

        if ($failure !== null) {
            return back()->withInput()->with('error', $failure);
        }

        return redirect()->route('washbays.index')->with('success', 'Washbay diperbarui.');
    }

    public function destroy(Washbay $washbay)
    {
        $deleted = DB::transaction(function () use ($washbay) {
            $lockedWashbay = Washbay::query()->lockForUpdate()->findOrFail($washbay->id);

            if ($lockedWashbay->status === 'in_use') {
                return false;
            }

            $lockedWashbay->delete();

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'Washbay sedang dipakai. Selesaikan service dulu sebelum dihapus.');
        }

        return redirect()->route('washbays.index')->with('success', 'Washbay dihapus.');
    }

    public function occupy(Request $request, Washbay $washbay)
    {
        $validated = $request->validate([
            'service_id' => [
                'required',
                'integer',
                $this->activeServiceRule((int) $washbay->branch_id),
            ],
        ]);

        $occupied = DB::transaction(function () use ($washbay, $validated) {
            $lockedWashbay = Washbay::query()->lockForUpdate()->findOrFail($washbay->id);

            if ($lockedWashbay->status !== 'available') {
                return false;
            }

            $service = Service::query()
                ->whereKey($validated['service_id'])
                ->where('branch_id', $lockedWashbay->branch_id)
                ->whereIn('done_status', [0, 1])
                ->lockForUpdate()
                ->first();

            if (! $service) {
                throw ValidationException::withMessages([
                    'service_id' => 'Pilih service aktif dari cabang washbay ini.',
                ]);
            }

            $this->ensureServiceIsNotAssigned((int) $service->id, $lockedWashbay->id);

            $lockedWashbay->update([
                'status' => 'in_use',
                'current_service_id' => $service->id,
            ]);

            return true;
        });

        if (! $occupied) {
            return back()->with('error', 'Washbay tidak tersedia untuk digunakan.');
        }

        return back()->with('success', 'Washbay sekarang dipakai untuk service.');
    }

    public function release(Washbay $washbay)
    {
        $released = DB::transaction(function () use ($washbay) {
            $lockedWashbay = Washbay::query()->lockForUpdate()->findOrFail($washbay->id);

            if ($lockedWashbay->status !== 'in_use') {
                return false;
            }

            $lockedWashbay->update([
                'status' => 'available',
                'current_service_id' => null,
            ]);

            return true;
        });

        if (! $released) {
            return back()->with('error', 'Washbay tidak sedang dipakai.');
        }

        return back()->with('success', 'Washbay dikosongkan.');
    }

    private function activeServiceRule(int $branchId): Exists
    {
        return Rule::exists('services', 'id')
            ->where('branch_id', $branchId)
            ->whereIn('done_status', [0, 1])
            ->whereNull('deleted_at');
    }

    private function updateServiceRule(Washbay $washbay, int $branchId): Exists
    {
        return Rule::exists('services', 'id')
            ->where('branch_id', $branchId)
            ->where(function ($query) use ($washbay) {
                $query->whereIn('done_status', [0, 1]);

                if ($washbay->status === 'in_use' && $washbay->current_service_id !== null) {
                    $query->orWhere('id', $washbay->current_service_id);
                }
            })
            ->whereNull('deleted_at');
    }

    private function ensureServiceIsNotAssigned(int $serviceId, int $washbayId): void
    {
        $assignedElsewhere = Washbay::withoutGlobalScopes()
            ->where('current_service_id', $serviceId)
            ->where('id', '!=', $washbayId)
            ->whereNull('deleted_at')
            ->exists();

        if ($assignedElsewhere) {
            throw ValidationException::withMessages([
                'service_id' => 'Service ini sudah menempati washbay lain.',
            ]);
        }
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
