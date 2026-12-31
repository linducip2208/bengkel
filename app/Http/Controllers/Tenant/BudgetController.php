<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

class BudgetController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->user($request);
        $validated = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', $this->activeAssignableBranchRule($user)],
        ]);
        $period = $validated['period'] ?? now()->format('Y-m');

        $query = Budget::with('branch')->where('period', $period);
        if (! empty($validated['branch_id'])) {
            $query->where('branch_id', $validated['branch_id']);
        }
        $budgets = $query->orderBy('category')->orderBy('branch_id')->get();

        $actualMap = [];
        foreach ($budgets as $budget) {
            $key = ($budget->branch_id ?? 'all').'|'.$budget->category;
            if (! isset($actualMap[$key])) {
                $actualMap[$key] = $this->actualForPeriod($period, $budget->category, $budget->branch_id);
            }
        }

        $periods = Budget::query()->distinct()->orderByDesc('period')->pluck('period');
        $branches = $this->availableBranches($user);

        return view('budgets.index', compact('budgets', 'period', 'periods', 'branches', 'actualMap'));
    }

    public function create(Request $request)
    {
        $user = $this->user($request);
        $branches = $this->availableBranches($user);
        $canSetGlobalBudget = $this->canSetGlobalBudget($user);

        return view('budgets.create', compact('branches', 'canSetGlobalBudget'));
    }

    public function store(Request $request)
    {
        $user = $this->user($request);
        $canSetGlobalBudget = $this->canSetGlobalBudget($user);

        $validated = $request->validate([
            'branch_id' => [
                $canSetGlobalBudget ? 'nullable' : 'required',
                'integer',
                $this->activeAssignableBranchRule($user),
            ],
            'category' => ['required', Rule::in(['revenue', 'expense'])],
            'period' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => 'nullable|string|max:5000',
        ]);

        Validator::make(
            ['period' => $validated['period']],
            ['period' => [$this->uniquePeriodRule($validated['branch_id'] ?? null, $validated['category'])]]
        )->validate();

        try {
            Budget::create($validated);
        } catch (QueryException $e) {
            return back()->withInput()->with('error', 'Budget untuk cabang, kategori, dan periode ini sudah ada.');
        }

        return redirect()->route('budgets.index', ['period' => $validated['period']])
            ->with('success', 'Budget berhasil ditambahkan.');
    }

    public function edit(Request $request, Budget $budget)
    {
        $user = $this->user($request);
        $branches = $this->availableBranches($user, $budget->branch_id);
        $canSetGlobalBudget = $this->canSetGlobalBudget($user);

        return view('budgets.edit', compact('budget', 'branches', 'canSetGlobalBudget'));
    }

    public function update(Request $request, Budget $budget)
    {
        $user = $this->user($request);
        $canSetGlobalBudget = $this->canSetGlobalBudget($user);

        $validated = $request->validate([
            'branch_id' => [
                $canSetGlobalBudget ? 'nullable' : 'required',
                'integer',
                $this->activeAssignableBranchRule($user, $budget->branch_id),
            ],
            'category' => ['required', Rule::in(['revenue', 'expense'])],
            'period' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => 'nullable|string|max:5000',
        ]);

        Validator::make(
            ['period' => $validated['period']],
            ['period' => [$this->uniquePeriodRule($validated['branch_id'] ?? null, $validated['category'], $budget)]]
        )->validate();

        try {
            $budget->update($validated);
        } catch (QueryException $e) {
            return back()->withInput()->with('error', 'Budget untuk cabang, kategori, dan periode ini sudah ada.');
        }

        return redirect()->route('budgets.index', ['period' => $validated['period']])
            ->with('success', 'Budget berhasil diperbarui.');
    }

    public function destroy(Budget $budget)
    {
        $budget->delete();

        return redirect()->route('budgets.index')->with('success', 'Budget berhasil dihapus.');
    }

    private function actualForPeriod(string $period, string $category, ?int $branchId = null): float
    {
        [$year, $month] = array_pad(explode('-', $period), 2, null);
        if (! $year || ! $month) {
            return 0;
        }

        $start = Carbon::createFromDate((int) $year, (int) $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        if ($category === 'revenue') {
            $query = Income::query()->withoutBranchScope()->whereBetween('income_date', [$start, $end]);
        } else {
            $query = Expense::query()->withoutBranchScope()->whereBetween('expense_date', [$start, $end]);
        }

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        return (float) $query->sum('amount');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function canSetGlobalBudget(User $user): bool
    {
        return $user->hasUnrestrictedBranchAccess() && ! session('current_branch_id');
    }

    private function activeAssignableBranchRule(User $user, ?int $includeBranchId = null): Exists
    {
        $rule = Rule::exists('branches', 'id')
            ->where(function ($query) use ($includeBranchId) {
                $query->where('is_active', true);

                if ($includeBranchId !== null) {
                    $query->orWhere('id', $includeBranchId);
                }
            });

        if (! $user->hasUnrestrictedBranchAccess()) {
            $rule->whereIn('id', $user->branchAccess()->branchIds);
        }

        return $rule;
    }

    private function uniquePeriodRule(?int $branchId, string $category, ?Budget $ignore = null): Unique
    {
        $rule = Rule::unique('budgets', 'period')
            ->where(function ($query) use ($branchId, $category) {
                $query->where('category', $category);

                if ($branchId === null) {
                    $query->whereNull('branch_id');
                } else {
                    $query->where('branch_id', $branchId);
                }
            });

        if ($ignore) {
            $rule->ignore($ignore->id);
        }

        return $rule;
    }

    private function availableBranches(User $user, ?int $includeBranchId = null)
    {
        $query = Branch::query()->where(function ($branches) use ($includeBranchId) {
            $branches->where('is_active', true);

            if ($includeBranchId !== null) {
                $branches->orWhereKey($includeBranchId);
            }
        });

        if (! $user->hasUnrestrictedBranchAccess()) {
            $query->whereIn('id', $user->branchAccess()->branchIds);
        }

        return $query->orderBy('name')->get();
    }
}
