<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\AuditLog;
use App\Models\Prescription;
use App\Services\Admin\AuditTrail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Spatie\Permission\Models\Role;

class AuditLogTest extends AdminPanelTestCase
{
    public function test_sign_ins_and_failed_attempts_are_recorded_without_what_was_typed(): void
    {
        $patient = $this->person('Patient', ['password' => Hash::make('Safe-Secret-42!')]);

        $this->post('/login', ['email' => 'My-Real-Password-1!', 'password' => 'Wrong-Secret-1!']);
        $this->post('/login', ['email' => $patient->email, 'password' => 'Safe-Secret-42!']);

        $this->assertTrue(AuditLog::query()->where('action', 'Failed sign-in')->where('level', 'warning')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'Signed in')->where('user_id', $patient->id)->exists());
        $this->assertStringNotContainsString('Real-Password', AuditLog::query()->get()->toJson());
        $this->assertStringNotContainsString('Wrong-Secret', AuditLog::query()->get()->toJson());
    }

    public function test_staff_changes_are_recorded_with_field_names_only(): void
    {
        $this->actingAs($this->admin)->put(route('roles.update', Role::findByName('Admin', 'web')->id), ['name' => 'Secret Name', 'permissions' => ['staff.users.view']]);

        $entry = AuditLog::query()->where('category', 'admin')->where('user_id', $this->admin->id)->sole();
        $this->assertSame(['name', 'permissions'], $entry->details['fields']);
        $this->assertStringNotContainsString('Secret Name', $entry->toJson());
    }

    public function test_a_patients_own_actions_are_not_recorded_as_staff_work(): void
    {
        $this->actingAs($this->person('Patient'))->patch(route('profile.update'), ['name' => 'New Name', 'email' => 'new@example.com']);

        $this->assertSame(0, AuditLog::query()->where('category', 'admin')->count());
    }

    public function test_errors_are_recorded_once_a_minute_and_hide_query_values(): void
    {
        $error = new RuntimeException('Broken page');
        report($error);
        report($error);
        report(new QueryException('sqlite', 'select * from patients where phone = ?', ['01811112222'], new RuntimeException('bad 01811112222')));

        $this->assertSame(1, AuditLog::query()->where('description', 'Broken page')->count());
        $this->assertStringNotContainsString('01811112222', AuditLog::query()->get()->toJson());
    }

    public function test_the_log_can_be_filtered(): void
    {
        AuditTrail::record('server', 'Scheduled task failed', 'backup', level: 'error');
        AuditTrail::record('security', 'Signed in', 'someone');

        $this->actingAs($this->admin)->get(route('admin.system-logs', ['category' => 'server', 'search' => 'backup']))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/SystemLogs')->has('logs.data', 1)->where('logs.data.0.description', 'backup')->has('server.php'));
    }

    public function test_old_entries_are_removed_after_a_year(): void
    {
        AuditTrail::record('server', 'Old', 'old');
        AuditLog::query()->update(['created_at' => now()->subDays(366)]);
        AuditTrail::record('server', 'New', 'new');

        $this->artisan('audit-logs:prune')->assertSuccessful();
        $this->assertSame(['New'], AuditLog::query()->pluck('action')->all());
    }

    public function test_every_prescription_change_is_in_its_history(): void
    {
        $prescription = Prescription::factory()->create();
        $prescription->update(['diagnosis' => 'Private illness']);
        $prescription->delete();

        $log = AuditLog::query()->where('category', 'prescription')->orderBy('id')->get();
        $this->assertSame(['Prescription written', 'Prescription changed', 'Prescription deleted'], $log->pluck('action')->all());
        $this->assertStringNotContainsString('Private illness', $log->toJson());
    }
}
