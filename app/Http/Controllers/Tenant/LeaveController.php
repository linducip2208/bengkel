<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\User;
use App\Support\BranchUserVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LeaveController extends Controller
{
    public function __construct(protected BranchUserVisibility $branchUserVisibility) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => 'nullable|in:pending,approved,rejected',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $leaves = Leave::with(['user', 'approver'])
            ->whereIn('user_id', $this->branchUserVisibility->users($actor)->select('users.id'))
            ->when(! empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(! empty($validated['user_id']), fn ($q) => $q->where('user_id', $validated['user_id']))
            ->latest()->paginate(20)->withQueryString();

        $users = $this->branchUserVisibility->users($actor)->orderBy('name')->get();
        $pendingCount = Leave::where('status', 'pending')
            ->whereIn('user_id', $this->branchUserVisibility->users($actor)->select('users.id'))
            ->count();

        return view('hrm.leaves.index', compact('leaves', 'users', 'pendingCount'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'type' => 'required|in:cuti,sakit,izin',
            'reason' => 'nullable|string|max:500',
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $created = DB::transaction(function () use ($validated, $actor) {
            $this->branchUserVisibility->users($actor)
                ->lockForUpdate()
                ->findOrFail($validated['user_id']);

            $overlappingLeaveExists = Leave::query()
                ->where('user_id', $validated['user_id'])
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $validated['end_date'])
                ->whereDate('end_date', '>=', $validated['start_date'])
                ->exists();

            if ($overlappingLeaveExists) {
                return false;
            }

            Leave::create($validated + ['status' => 'pending']);

            return true;
        });

        if (! $created) {
            throw ValidationException::withMessages([
                'start_date' => 'Pengajuan cuti bertabrakan dengan cuti yang masih menunggu atau sudah disetujui.',
            ]);
        }

        return back()->with('success', 'Pengajuan cuti berhasil dibuat.');
    }

    public function approve(Request $request, Leave $leave): RedirectResponse
    {
        $actor = $this->authorizedActorForLeave($request, $leave);

        $approved = DB::transaction(function () use ($leave, $actor) {
            $lockedLeave = Leave::query()->lockForUpdate()->findOrFail($leave->id);
            abort_unless($this->branchUserVisibility->users($actor)->whereKey($lockedLeave->user_id)->exists(), 404);

            if ($lockedLeave->status !== 'pending') {
                return false;
            }

            $lockedLeave->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            return true;
        });

        if (! $approved) {
            return back()->with('error', 'Pengajuan cuti ini sudah diproses.');
        }

        return back()->with('success', 'Cuti disetujui.');
    }

    public function reject(Request $request, Leave $leave): RedirectResponse
    {
        $validated = $request->validate(['rejection_reason' => 'nullable|string|max:500']);
        $actor = $this->authorizedActorForLeave($request, $leave);

        $rejected = DB::transaction(function () use ($leave, $validated, $actor) {
            $lockedLeave = Leave::query()->lockForUpdate()->findOrFail($leave->id);
            abort_unless($this->branchUserVisibility->users($actor)->whereKey($lockedLeave->user_id)->exists(), 404);

            if ($lockedLeave->status !== 'pending') {
                return false;
            }

            $lockedLeave->update([
                'status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => $validated['rejection_reason'] ?? null,
            ]);

            return true;
        });

        if (! $rejected) {
            return back()->with('error', 'Pengajuan cuti ini sudah diproses.');
        }

        return back()->with('success', 'Cuti ditolak.');
    }

    public function destroy(Request $request, Leave $leave): RedirectResponse
    {
        $this->authorizedActorForLeave($request, $leave);
        $leave->delete();

        return back()->with('success', 'Cuti dihapus.');
    }

    private function authorizedActorForLeave(Request $request, Leave $leave): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        abort_unless($this->branchUserVisibility->users($actor)->whereKey($leave->user_id)->exists(), 404);

        return $actor;
    }
}
