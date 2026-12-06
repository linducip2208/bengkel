<?php

namespace App\Services;

use App\Models\Income;
use Illuminate\Support\Facades\DB;

class IncomeService extends BaseService
{
    public function create(array $data): Income
    {
        return DB::transaction(function () use ($data) {
            $data['created_by'] = auth()->id() ?? 1;
            $income = Income::create($data);
            app(AutoJournalService::class)->journalIncome($income);

            return $income;
        });
    }

    public function update(Income $income, array $data): Income
    {
        $income->update($data);

        return $income;
    }

    public function getTotalBetween($start, $end): float
    {
        return Income::whereBetween('income_date', [$start, $end])->sum('amount');
    }
}
