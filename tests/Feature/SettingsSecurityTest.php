<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SettingsSecurityTest extends WorkshopFlowTestCase
{
    public function test_settings_view_redacts_secrets_and_view_only_users_cannot_update_them(): void
    {
        Setting::create(['key' => 'smtp_password', 'value' => 'smtp-secret-value', 'group' => 'email']);
        Setting::create(['key' => 'whatsapp_api_key', 'value' => 'whatsapp-secret-value', 'group' => 'whatsapp']);

        $viewer = $this->userWithPermissions('settings_auditor', ['settings.view']);
        $this->actingAs($viewer)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('smtp-secret-value')
            ->assertDontSee('whatsapp-secret-value')
            ->assertSee('(tersimpan)');

        $this->post(route('settings.update'), [
            'settings' => ['company_name' => 'Unauthorized update'],
        ])->assertForbidden();

        $this->assertSame('smtp-secret-value', Setting::where('key', 'smtp_password')->value('value'));
        $this->assertSame('whatsapp-secret-value', Setting::where('key', 'whatsapp_api_key')->value('value'));
    }

    public function test_blank_secret_fields_preserve_credentials_and_valid_logo_upload_is_stored_safely(): void
    {
        Storage::fake('public');
        Setting::create(['key' => 'smtp_password', 'value' => 'smtp-secret-value', 'group' => 'email']);
        Setting::create(['key' => 'whatsapp_api_key', 'value' => 'whatsapp-secret-value', 'group' => 'whatsapp']);
        $editor = $this->userWithPermissions('settings_editor', ['settings.edit']);

        $this->actingAs($editor)
            ->post(route('settings.update'), [
                'settings' => [
                    'company_name' => 'Bengkel Aman',
                    'smtp_password' => '',
                    'whatsapp_api_key' => '',
                ],
                'logo' => UploadedFile::fake()->image('logo.png', 120, 80),
            ])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('success', 'Pengaturan berhasil disimpan.');

        $this->assertSame('smtp-secret-value', Setting::where('key', 'smtp_password')->value('value'));
        $this->assertSame('whatsapp-secret-value', Setting::where('key', 'whatsapp_api_key')->value('value'));
        $this->assertSame('Bengkel Aman', Setting::where('key', 'company_name')->value('value'));
        $this->assertDatabaseMissing('settings', ['key' => 'logo']);

        $logoPath = Setting::where('key', 'company_logo')->value('value');
        $this->assertIsString($logoPath);
        Storage::disk('public')->assertExists($logoPath);

        $this->post(route('settings.update'), [
            'settings' => [
                'smtp_password' => 'new-smtp-secret',
                'whatsapp_api_key' => 'new-whatsapp-secret',
            ],
        ])->assertRedirect(route('settings.index'));

        $this->assertSame('new-smtp-secret', Setting::where('key', 'smtp_password')->value('value'));
        $this->assertSame('new-whatsapp-secret', Setting::where('key', 'whatsapp_api_key')->value('value'));
    }

    public function test_logo_upload_rejects_non_image_files_without_saving_settings(): void
    {
        Storage::fake('public');
        $editor = $this->userWithPermissions('settings_logo_editor', ['settings.edit']);

        $this->actingAs($editor)
            ->from(route('settings.index'))
            ->post(route('settings.update'), [
                'settings' => ['company_name' => 'Should not save'],
                'logo' => UploadedFile::fake()->create('payload.php', 10, 'application/x-php'),
            ])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHasErrors('logo');

        $this->assertDatabaseMissing('settings', ['key' => 'company_name']);
        $this->assertDatabaseMissing('settings', ['key' => 'company_logo']);
        Storage::disk('public')->assertMissing('settings/payload.php');
    }

    public function test_backup_download_validates_filename_and_requires_its_specific_permission(): void
    {
        $viewer = $this->userWithPermissions('backup_page_viewer', ['settings.view']);
        $this->actingAs($viewer)
            ->get(route('settings.backup-download', ['file' => 'backup-20261228-010203.sql']))
            ->assertForbidden();

        $downloader = $this->userWithPermissions('backup_downloader', ['backup.download']);
        $this->actingAs($downloader)
            ->from(route('settings.backup-page'))
            ->get(route('settings.backup-download', ['file' => '../.env']))
            ->assertRedirect(route('settings.backup-page'))
            ->assertSessionHasErrors('file');

        $this->get(route('settings.backup-download', ['file' => 'backup-20261228-010203-AbCd1234.sql']))
            ->assertRedirect()
            ->assertSessionHas('error', 'File tidak ditemukan.');
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWithPermissions(string $roleName, array $permissions): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $role->givePermissionTo(collect($permissions)
            ->map(fn (string $permission) => Permission::findOrCreate($permission, 'web')));

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
