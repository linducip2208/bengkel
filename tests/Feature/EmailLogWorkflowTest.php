<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class EmailLogWorkflowTest extends WorkshopFlowTestCase
{
    public function test_email_logs_filter_by_status_and_search_and_escape_message_content(): void
    {
        $sent = EmailLog::create([
            'to' => 'customer.sent@example.test',
            'subject' => 'Invoice sent to customer',
            'body' => 'Invoice details',
            'status' => 'sent',
        ]);
        $failed = EmailLog::create([
            'to' => 'customer.failed@example.test',
            'subject' => 'Payment failure notice',
            'body' => '<script>alert(1)</script>',
            'status' => 'failed',
            'error_message' => 'SMTP connection failed',
        ]);
        $viewer = $this->userWithPermissions('email_log_auditor', ['email-log.view']);

        $this->actingAs($viewer)
            ->get(route('email-logs.index', [
                'status' => 'failed',
                'search' => 'Payment failure',
            ]))
            ->assertOk()
            ->assertSee($failed->to)
            ->assertSee($failed->subject)
            ->assertDontSee($sent->to)
            ->assertDontSee($sent->subject);

        $this->get(route('email-logs.show', $failed))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('SMTP connection failed');

        $this->get(route('email-logs.index', ['status' => 'queued']))
            ->assertSessionHasErrors('status');

        $this->get(route('email-logs.index', ['search' => str_repeat('x', 256)]))
            ->assertSessionHasErrors('search');
    }

    public function test_email_log_view_and_delete_permissions_are_enforced(): void
    {
        $log = EmailLog::create([
            'to' => 'restricted@example.test',
            'subject' => 'Restricted notice',
            'body' => 'Sensitive body',
            'status' => 'sent',
        ]);
        $unauthorized = User::factory()->create(['is_active' => true]);

        $this->actingAs($unauthorized)
            ->get(route('email-logs.index'))
            ->assertForbidden();

        $viewer = $this->userWithPermissions('email_log_viewer', ['email-log.view']);
        $this->actingAs($viewer)
            ->delete(route('email-logs.destroy', $log))
            ->assertForbidden();

        $deleter = $this->userWithPermissions('email_log_deleter', [
            'email-log.view',
            'email-log.delete',
        ]);
        $this->actingAs($deleter)
            ->delete(route('email-logs.destroy', $log))
            ->assertRedirect(route('email-logs.index'));

        $this->assertSoftDeleted('email_logs', ['id' => $log->id]);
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
