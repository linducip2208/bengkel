<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private const SENSITIVE_SETTING_KEYS = ['smtp_password', 'whatsapp_api_key', 'sms_api_key'];

    public function __construct(protected SettingsService $service) {}

    public function index(): View
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();
        $hasSmtpPassword = ! empty($settings['smtp_password']);
        $hasWhatsappApiKey = ! empty($settings['whatsapp_api_key']);
        unset($settings['smtp_password'], $settings['whatsapp_api_key'], $settings['sms_api_key']);

        $emailSettings = $settings;
        $invoiceSettings = $settings;
        $whatsappSettings = $settings;
        $notificationSettings = $settings;

        return view('settings.index', compact(
            'settings',
            'emailSettings',
            'invoiceSettings',
            'whatsappSettings',
            'notificationSettings',
            'hasSmtpPassword',
            'hasWhatsappApiKey',
        ));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->except(['_token', '_method']);

        $rules = [
            'settings' => 'sometimes|array',
            'settings.*' => 'nullable|string|max:5000',
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
        foreach (array_diff_key($data, array_flip(['settings', 'logo'])) as $key => $value) {
            $rules[$key] = 'nullable|string|max:5000';
        }
        $request->validate($rules);

        // Handle nested settings[xxx] array
        if (isset($data['settings']) && is_array($data['settings'])) {
            foreach ($data['settings'] as $key => $value) {
                $this->storeSetting((string) $key, $value);
            }
            unset($data['settings']);
        }

        // Handle logo upload
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('settings', 'public');
            $this->storeSetting('company_logo', $path);
        }
        unset($data['logo']);

        // Handle remaining flat fields
        foreach ($data as $key => $value) {
            if (! in_array($key, ['_token', '_method'])) {
                $this->storeSetting((string) $key, $value);
            }
        }

        return redirect()->route('settings.index')
            ->with('success', 'Pengaturan berhasil disimpan.');
    }

    public function backupPage(): View
    {
        return view('settings.backup');
    }

    public function backup()
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $db = config('database.connections.mysql');
        $filename = 'backup-'.now()->format('Ymd-His').'-'.Str::random(8).'.sql';
        $path = $dir.'/'.$filename;
        $cmd = sprintf('mysqldump --user=%s --password=%s --host=%s --port=%s %s > %s',
            escapeshellarg($db['username']), escapeshellarg($db['password']),
            escapeshellarg($db['host']), escapeshellarg($db['port']),
            escapeshellarg($db['database']), escapeshellarg($path));
        exec($cmd, output: $output, result_code: $exitCode);
        if ($exitCode === 0) {
            return response()->download($path)->deleteFileAfterSend();
        }

        return back()->with('error', 'Backup gagal.');
    }

    public function backupDownload(Request $request)
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'regex:/\Abackup-\d{8}-\d{6}(?:-[A-Za-z0-9]{8})?\.sql\z/'],
        ]);
        $directory = realpath(storage_path('app/backups'));
        $requestedPath = $directory ? $directory.DIRECTORY_SEPARATOR.$validated['file'] : null;
        $path = $requestedPath && ! is_link($requestedPath) ? realpath($requestedPath) : false;

        if (! $directory || ! $path || ! is_file($path) || dirname($path) !== $directory) {
            return back()->with('error', 'File tidak ditemukan.');
        }

        return response()->download($path);
    }

    public function cacheClear()
    {
        Artisan::call('optimize:clear');

        return back()->with('success', 'Cache cleared.');
    }

    public function optimize()
    {
        Artisan::call('optimize');

        return back()->with('success', 'Optimized.');
    }

    private function storeSetting(string $key, mixed $value): void
    {
        if (
            in_array($key, self::SENSITIVE_SETTING_KEYS, true)
            && ($value === null || (is_string($value) && trim($value) === ''))
        ) {
            return;
        }

        $this->service->set($key, $value);
    }
}
