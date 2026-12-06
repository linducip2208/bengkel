<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Service;
use App\Support\IdentityNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class CustomerPortalController extends Controller
{
    public function loginForm()
    {
        if (Session::has('customer_id')) {
            return redirect()->route('customer.dashboard');
        }

        return view('public.customer-login');
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'password' => 'required|string',
        ]);

        $phone = preg_replace('/[^0-9]/', '', $validated['phone']);
        // Nomor tersimpan ternormalisasi (+62…) sejak Customer::saving;
        // tetap dukung format mentah lawas agar login lama tidak putus.
        $phoneFormats = array_values(array_unique(array_filter([
            $phone,
            '0'.ltrim($phone, '0'),
            '62'.ltrim($phone, '0'),
            IdentityNormalizer::indonesianPhone($phone),
        ])));

        $customer = Customer::withoutGlobalScopes()
            ->where(function ($q) use ($phoneFormats) {
                foreach ($phoneFormats as $p) {
                    $q->orWhere('phone', $p);
                }
            })
            ->first();

        if (! $customer) {
            return back()->withInput()->with('error', 'Nomor HP atau password salah.');
        }

        // Jika belum set portal_password, izinkan first-time setup pakai password 6 digit terakhir HP
        if (! $customer->portal_password) {
            $defaultPass = substr($phone, -6);
            if ($validated['password'] !== $defaultPass) {
                return back()->withInput()->with('error', 'Nomor HP atau password salah.');
            }
        } elseif (! Hash::check($validated['password'], $customer->portal_password)) {
            return back()->withInput()->with('error', 'Nomor HP atau password salah.');
        }

        $request->session()->regenerate();
        Session::put('customer_id', $customer->id);
        $customer->update(['portal_last_login' => now()]);

        return redirect()->route('customer.dashboard');
    }

    public function dashboard()
    {
        $customer = $this->currentCustomer();
        $invoices = Invoice::withoutGlobalScopes()->where('customer_id', $customer->id)->latest()->limit(10)->get();
        $services = Service::withoutGlobalScopes()->where('customer_id', $customer->id)->with('vehicle', 'repairCategory')->latest('service_date')->limit(10)->get();

        return view('public.customer-dashboard', compact('customer', 'invoices', 'services'));
    }

    public function changePassword(Request $request)
    {
        $customer = $this->currentCustomer();
        $rules = ['new_password' => 'required|string|min:8|different:current_password'];
        // If a portal password already exists, require proof of the old one.
        // First-time setup (portal_password null, default 6-digit login) is exempt.
        if (! empty($customer->portal_password)) {
            $rules['current_password'] = 'required|string';
        }
        $validated = $request->validate($rules);
        if (! empty($customer->portal_password) && ! Hash::check($validated['current_password'], $customer->portal_password)) {
            return back()->withErrors(['current_password' => 'Password lama salah.']);
        }
        $customer->update(['portal_password' => Hash::make($validated['new_password'])]);

        return back()->with('success', 'Password berhasil diubah.');
    }

    public function invoiceDetail($id)
    {
        $customer = $this->currentCustomer();
        $invoice = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->with(['items.product', 'paymentRecords.paymentMethod', 'voucherUsages.voucher'])
            ->findOrFail($id);

        $totalPaid = (float) $invoice->paid_amount;
        $dpAmount = max(0, (float) ($invoice->dp_amount ?? 0));
        $remaining = max($invoice->grand_total - $totalPaid - $dpAmount, 0);

        return view('public.customer-invoice', compact('customer', 'invoice', 'totalPaid', 'dpAmount', 'remaining'));
    }

    public function serviceDetail($id)
    {
        $customer = $this->currentCustomer();
        $service = Service::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->with(['vehicle', 'repairCategory', 'technicians', 'jobcardDetail', 'invoice.items'])
            ->findOrFail($id);

        return view('public.customer-service', compact('customer', 'service'));
    }

    public function uploadPayment(Request $request, $id)
    {
        $customer = $this->currentCustomer();
        $invoice = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->findOrFail($id);

        $request->validate([
            'payment_proof' => 'required|image|max:5120',
            'notes' => 'nullable|string|max:500',
        ]);

        $path = $request->file('payment_proof')->store('payment-proofs/'.$invoice->id, 'local');

        // Uploading a proof is only an evidence submission. It must NOT mutate
        // payment_status / paid_amount — those are owned by PaymentService and
        // only change after admin verifies and records the actual payment.
        $invoice->update([
            'payment_proof' => $path,
        ]);

        ActivityLog::record('payment.proof_upload', $invoice, "Customer upload bukti bayar invoice {$invoice->invoice_number}");

        return back()->with('success', 'Bukti pembayaran berhasil diupload. Admin akan memverifikasi.');
    }

    public function logout(Request $request)
    {
        Session::forget('customer_id');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('customer.login')->with('success', 'Logout berhasil.');
    }

    private function currentCustomer(): Customer
    {
        $id = Session::get('customer_id');
        abort_unless($id, 403);

        return Customer::withoutGlobalScopes()->findOrFail($id);
    }
}
