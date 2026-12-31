<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceTechnician;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommissionController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|in:unpaid,paid',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = ServiceTechnician::with(['service.customer', 'service.vehicle', 'user'])
            ->whereHas('service', fn ($q) => $q->where('done_status', 2));

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }
        if (! empty($validated['status'])) {
            if ($validated['status'] === 'unpaid') {
                $query->whereNull('paid_at');
            } elseif ($validated['status'] === 'paid') {
                $query->whereNotNull('paid_at');
            }
        }
        if (! empty($validated['date_from'])) {
            $query->whereHas('service', fn ($q) => $q->whereDate('service_date', '>=', $validated['date_from']));
        }
        if (! empty($validated['date_to'])) {
            $query->whereHas('service', fn ($q) => $q->whereDate('service_date', '<=', $validated['date_to']));
        }

        $rows = $query->latest()->paginate(30)->withQueryString();

        $summary = [
            'total_unpaid' => ServiceTechnician::unpaid()
                ->whereHas('service', fn ($q) => $q->where('done_status', 2))
                ->sum('commission_amt') ?? 0,
            'total_paid_month' => ServiceTechnician::paid()
                ->whereHas('service')
                ->whereMonth('paid_at', now()->month)
                ->whereYear('paid_at', now()->year)
                ->sum('commission_amt') ?? 0,
            'pending_count' => ServiceTechnician::unpaid()
                ->whereHas('service', fn ($q) => $q->where('done_status', 2))
                ->count(),
        ];

        $technicians = User::query()
            ->whereIn('id', ServiceTechnician::query()->whereHas('service')->select('user_id'))
            ->orderBy('name')
            ->get();

        return view('commissions.index', compact('rows', 'summary', 'technicians'));
    }

    public function startJob(ServiceTechnician $serviceTechnician)
    {
        $started = DB::transaction(function () use ($serviceTechnician) {
            $lockedAssignment = ServiceTechnician::query()->lockForUpdate()->findOrFail($serviceTechnician->id);
            abort_unless($lockedAssignment->service instanceof Service, 404);

            if ($lockedAssignment->started_at) {
                return false;
            }

            $lockedAssignment->update(['started_at' => now()]);

            return true;
        });

        if (! $started) {
            return back()->with('error', 'Pekerjaan teknisi ini sudah dimulai.');
        }

        return back()->with('success', 'Timer teknisi dimulai.');
    }

    public function finishJob(ServiceTechnician $serviceTechnician)
    {
        $finished = DB::transaction(function () use ($serviceTechnician) {
            $lockedAssignment = ServiceTechnician::query()->lockForUpdate()->findOrFail($serviceTechnician->id);
            abort_unless($lockedAssignment->service instanceof Service, 404);

            if (! $lockedAssignment->started_at || $lockedAssignment->finished_at) {
                return false;
            }

            $lockedAssignment->update(['finished_at' => now()]);

            return true;
        });

        if (! $finished) {
            $message = $serviceTechnician->started_at
                ? 'Pekerjaan teknisi ini sudah selesai.'
                : 'Pekerjaan belum dimulai.';

            return back()->with('error', $message);
        }

        return back()->with('success', 'Timer teknisi dihentikan.');
    }

    public function markPaid(Request $request, ServiceTechnician $serviceTechnician)
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:5000',
        ]);

        $result = DB::transaction(function () use ($serviceTechnician, $validated) {
            $lockedAssignment = ServiceTechnician::query()->lockForUpdate()->findOrFail($serviceTechnician->id);
            $service = $lockedAssignment->service;
            abort_unless($service instanceof Service, 404);

            if ($lockedAssignment->paid_at) {
                return 'paid';
            }

            if ($service->done_status !== 2) {
                return 'incomplete';
            }

            $attributes = [
                'paid_at' => now(),
                'paid_by' => auth()->id(),
            ];
            if (array_key_exists('notes', $validated)) {
                $attributes['notes'] = $validated['notes'];
            }

            $lockedAssignment->update($attributes);

            return 'marked';
        });

        if ($result === 'paid') {
            return back()->with('error', 'Komisi ini sudah dibayar.');
        }
        if ($result === 'incomplete') {
            return back()->with('error', 'Komisi hanya dapat dibayar setelah service selesai.');
        }

        return back()->with('success', 'Komisi ditandai sudah dibayar.');
    }

    public function markPaidBatch(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:service_technicians,id',
        ]);

        $count = ServiceTechnician::whereIn('id', $validated['ids'])
            ->whereNull('paid_at')
            ->whereHas('service', fn ($query) => $query->where('done_status', 2))
            ->update([
                'paid_at' => now(),
                'paid_by' => auth()->id(),
            ]);

        return back()->with('success', "{$count} komisi ditandai sudah dibayar.");
    }

    public function report(Request $request)
    {
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);
        $from = $validated['date_from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['date_to'] ?? now()->endOfMonth()->toDateString();
        $completedServices = Service::query()
            ->whereBetween('service_date', [$from, $to.' 23:59:59'])
            ->where('done_status', 2)
            ->select('id');

        $rows = DB::table('service_technicians')
            ->join('users', 'service_technicians.user_id', '=', 'users.id')
            ->join('services', 'service_technicians.service_id', '=', 'services.id')
            ->whereIn('service_technicians.service_id', $completedServices)
            ->whereNull('service_technicians.deleted_at')
            ->select(
                'users.id as user_id',
                'users.name as technician',
                DB::raw('COUNT(service_technicians.id) as service_count'),
                DB::raw('SUM(service_technicians.commission_amt) as total_commission'),
                DB::raw('SUM(CASE WHEN service_technicians.paid_at IS NULL THEN service_technicians.commission_amt ELSE 0 END) as unpaid')
            )
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total_commission')
            ->get();

        return view('commissions.report', compact('rows', 'from', 'to'));
    }
}
