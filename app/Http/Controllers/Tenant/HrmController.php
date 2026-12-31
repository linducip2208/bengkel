<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Salary;
use App\Models\ServiceTechnician;
use App\Models\User;
use App\Support\BranchUserVisibility;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrmController extends Controller
{
    public function __construct(protected BranchUserVisibility $branchUserVisibility) {}

    // === ATTENDANCE ===
    public function attendanceIndex(Request $request)
    {
        $validated = $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $month = $validated['month'] ?? now()->format('Y-m');
        [$year, $monthNum] = explode('-', $month);

        $users = $this->branchUserVisibility->users($actor)->orderBy('name')->get();
        $attendances = Attendance::whereYear('date', $year)->whereMonth('date', $monthNum)
            ->get()->groupBy('user_id');

        return view('hrm.attendance', compact('users', 'attendances', 'month', 'year', 'monthNum'));
    }

    public function clockIn(Request $request)
    {
        $validated = $request->validate([
            'location' => 'nullable|string|max:100',
        ]);
        $now = now();
        $today = $now->copy()->startOfDay();
        $existing = Attendance::where('user_id', auth()->id())->where('date', $today)->first();
        if ($existing && $existing->clock_in) {
            return back()->with('error', 'Sudah clock-in hari ini.');
        }

        $clockIn = $now->format('H:i:s');
        $isLate = $now->hour >= 9; // Mulai pukul 09.00 dihitung terlambat.

        Attendance::updateOrCreate(
            ['user_id' => auth()->id(), 'date' => $today],
            [
                'branch_id' => session('current_branch_id'),
                'clock_in' => $now,
                'clock_in_location' => $validated['location'] ?? null,
                'status' => $isLate ? 'late' : 'present',
            ]
        );
        ActivityLog::record('attendance.clock_in', null, auth()->user()->name.' clock-in jam '.$clockIn);

        return back()->with('success', 'Clock-in tercatat: '.$clockIn);
    }

    public function clockOut(Request $request)
    {
        $validated = $request->validate([
            'location' => 'nullable|string|max:100',
        ]);
        $now = now();
        $today = $now->copy()->startOfDay();
        $att = Attendance::where('user_id', auth()->id())->where('date', $today)->first();
        if (! $att || ! $att->clock_in) {
            return back()->with('error', 'Belum clock-in.');
        }
        if ($att->clock_out) {
            return back()->with('error', 'Sudah clock-out.');
        }

        $att->update(['clock_out' => $now, 'clock_out_location' => $validated['location'] ?? null]);
        ActivityLog::record('attendance.clock_out', null, auth()->user()->name.' clock-out jam '.$now->format('H:i:s'));

        return back()->with('success', 'Clock-out tercatat.');
    }

    // === SALARY ===
    public function salaryIndex(Request $request)
    {
        $validated = $request->validate([
            'year' => 'nullable|integer|between:2020,2100',
            'month' => 'nullable|integer|between:1,12',
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $year = (int) ($validated['year'] ?? now()->year);
        $month = (int) ($validated['month'] ?? now()->month);
        $visibleUserIds = $this->branchUserVisibility->users($actor)->select('users.id');
        $salaries = Salary::with('user')
            ->whereIn('user_id', $visibleUserIds)
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->get();
        $users = $this->branchUserVisibility->users($actor)->orderBy('name')->get();

        return view('hrm.salary', compact('salaries', 'users', 'year', 'month'));
    }

    public function salaryGenerate(Request $request)
    {
        $validated = $request->validate([
            'period_year' => 'required|integer|min:2020|max:2100',
            'period_month' => 'required|integer|between:1,12',
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $users = $this->branchUserVisibility->users($actor)
            ->where('base_salary', '>', 0)
            ->get();
        $userIds = $users->modelKeys();
        $attendanceByUser = Attendance::query()
            ->whereIn('user_id', $userIds)
            ->whereYear('date', $validated['period_year'])
            ->whereMonth('date', $validated['period_month'])
            ->select('user_id')
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS days_present', ['present', 'late'])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS days_absent', ['absent'])
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');
        $commissionByUser = ServiceTechnician::query()
            ->whereIn('user_id', $userIds)
            ->whereHas('service', fn ($query) => $query
                ->whereYear('service_date', $validated['period_year'])
                ->whereMonth('service_date', $validated['period_month']))
            ->select('user_id')
            ->selectRaw('SUM(commission_amt) AS commission_total')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');
        $generatedCount = 0;
        $skippedPaidCount = 0;

        DB::transaction(function () use (
            $users,
            $validated,
            $attendanceByUser,
            $commissionByUser,
            &$generatedCount,
            &$skippedPaidCount,
        ) {
            $salariesByUser = Salary::query()
                ->whereIn('user_id', $users->modelKeys())
                ->where('period_year', $validated['period_year'])
                ->where('period_month', $validated['period_month'])
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            foreach ($users as $u) {
                $attendance = $attendanceByUser->get($u->id);
                $daysPresent = (int) data_get($attendance, 'days_present', 0);
                $daysAbsent = (int) data_get($attendance, 'days_absent', 0);
                $commission = (float) data_get($commissionByUser->get($u->id), 'commission_total', 0);

                $base = (float) $u->base_salary;
                $net = $base + $commission;

                $salary = $salariesByUser->get($u->id);

                if ($salary?->status === 'paid') {
                    $skippedPaidCount++;

                    continue;
                }

                $values = [
                    'base_salary' => $base,
                    'commission_total' => $commission,
                    'allowance' => 0,
                    'deduction' => 0,
                    'net_salary' => $net,
                    'days_present' => $daysPresent,
                    'days_absent' => $daysAbsent,
                    'status' => 'draft',
                ];

                if ($salary) {
                    $salary->update($values);
                } else {
                    Salary::create($values + [
                        'user_id' => $u->id,
                        'period_year' => $validated['period_year'],
                        'period_month' => $validated['period_month'],
                    ]);
                }

                $generatedCount++;
            }
        });

        ActivityLog::record('salary.generate', null, "Generate gaji periode {$validated['period_month']}/{$validated['period_year']}");

        return back()->with('success', "Gaji diproses untuk {$generatedCount} karyawan; {$skippedPaidCount} slip yang sudah dibayar dilewati.");
    }

    public function salaryMarkPaid(Request $request, Salary $salary)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        abort_unless($this->branchUserVisibility->users($actor)->whereKey($salary->user_id)->exists(), 404);

        $paid = DB::transaction(function () use ($salary, $actor) {
            $lockedSalary = Salary::query()->lockForUpdate()->findOrFail($salary->id);
            abort_unless($this->branchUserVisibility->users($actor)->whereKey($lockedSalary->user_id)->exists(), 404);

            if ($lockedSalary->status === 'paid') {
                return false;
            }

            $lockedSalary->update(['status' => 'paid', 'paid_at' => now()]);

            return true;
        });

        if (! $paid) {
            return back()->with('error', 'Gaji ini sudah ditandai dibayar.');
        }

        $salary->refresh();
        ActivityLog::record('salary.paid', $salary, "Gaji dibayar untuk user {$salary->user->name}");

        return back()->with('success', 'Gaji ditandai sudah dibayar.');
    }

    public function salarySlip(Request $request, Salary $salary)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        abort_unless($this->branchUserVisibility->users($actor)->whereKey($salary->user_id)->exists(), 404);

        $salary->load('user');
        $pdf = Pdf::loadView('hrm.salary-slip', compact('salary'));

        return $pdf->download("slip-gaji-{$salary->user->name}-{$salary->period_month}-{$salary->period_year}.pdf");
    }
}
