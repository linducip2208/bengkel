<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PettyCash;
use Illuminate\Http\Request;

class PettyCashController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'type' => 'nullable|in:in,out,replenish',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = PettyCash::with('creator');
        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }
        if (! empty($validated['date_from'])) {
            $query->whereDate('date', '>=', $validated['date_from']);
        }
        if (! empty($validated['date_to'])) {
            $query->whereDate('date', '<=', $validated['date_to']);
        }
        $rows = $query->latest('date')->paginate(30)->withQueryString();

        $balance = (float) PettyCash::where('type', 'in')->sum('amount')
                 + (float) PettyCash::where('type', 'replenish')->sum('amount')
                 - (float) PettyCash::where('type', 'out')->sum('amount');

        return view('petty-cash.index', compact('rows', 'balance'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'type' => 'required|in:in,out,replenish',
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999999.99'],
            'description' => 'required|string|max:255',
            'reference' => 'nullable|string|max:50',
        ]);
        $validated['created_by'] = auth()->id();
        $tx = PettyCash::create($validated);
        ActivityLog::record('petty_cash.create', $tx, "Petty cash {$validated['type']}: {$validated['description']}");

        return back()->with('success', 'Transaksi kas kecil tercatat.');
    }

    public function destroy(PettyCash $pettyCash)
    {
        ActivityLog::record('petty_cash.delete', $pettyCash, "Hapus petty cash {$pettyCash->description}");
        $pettyCash->delete();

        return back()->with('success', 'Transaksi dihapus.');
    }
}
