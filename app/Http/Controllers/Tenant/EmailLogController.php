<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => 'nullable|in:sent,failed',
            'search' => 'nullable|string|max:255',
        ]);

        $query = EmailLog::query();
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['search'])) {
            $query->where(function ($q) use ($validated) {
                $q->where('to', 'like', '%'.$validated['search'].'%')
                    ->orWhere('subject', 'like', '%'.$validated['search'].'%');
            });
        }
        $logs = $query->latest()->paginate(30)->withQueryString();

        return view('email-logs.index', compact('logs'));
    }

    public function show(EmailLog $emailLog)
    {
        return view('email-logs.show', ['log' => $emailLog]);
    }

    public function destroy(EmailLog $emailLog)
    {
        $emailLog->delete();

        return redirect()->route('email-logs.index')->with('success', 'Log dihapus.');
    }
}
