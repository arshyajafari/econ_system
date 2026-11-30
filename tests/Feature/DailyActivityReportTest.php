<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DailyActivityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_create_and_edit_own_activity_report_and_edit_is_audited(): void
    {
        // Keep this report inside its retention window regardless of the CI calendar date.
        $this->travelTo(\\Illuminate\\Support\\Carbon::parse('2026-11-10 12:00:00', 'Asia/Tehran'));
        [$employee, $user, $token] = $this->createEmployeeUser('scientific visitor');

        $payload = [
            'visit_date' => '2026-11-07',
            'visit_time' => '10:30',
            'organization_name' => 'داروخانه نمونه',
            'contact_name' => 'مسئول فنی',
            'contact_type' => 'in_person',
            'purpose' => 'معرفی محصول',
            'discussion' => 'شرح مذاکره اولیه',
            'employee_question' => 'آیا موجودی کافی است؟',
            'audience_feedback' => 'نیاز به بررسی دارد',
            'outcome' => 'پیگیری هفته آینده',
            'result' => 'follow_up',
        ];

        $created = $this->withToken($token)
            ->postJson('/api/v1/daily-activity-reports', $payload)
            ->assertCreated()
            ->assertJsonPath('result', 'follow_up');

        $id = DB::table('daily_activity_reports')->value('id');

        $this->withToken($token)
            ->putJson('/api/v1/daily-activity-reports/' . $id, [
                ...$payload,
                'discussion' => 'شرح مذاکره اصلاح‌شده',
                // Edit reasons are optional; the revision itself remains auditable.
            ])
            ->assertOk()
            ->assertJsonPath('discussion', 'شرح مذاکره اصلاح‌شده');

        $this->assertDatabaseHas('daily_activity_report_revisions', [
            'report_id' => $id,
            'user_id' => $user->id,
            'reason' => null,
        ]);
        $this->assertDatabaseHas('daily_activity_reports', [
            'id' => $id,
            'employee_id' => $employee,
            'employee_name_snapshot' => 'Test Employee',
            'retention_until' => '2026-11-24',
        ]);
    }

    public function test_employee_cannot_edit_another_employees_report(): void
    {
        [, , $ownerToken] = $this->createEmployeeUser('sales visitor', 'Owner');
        [$otherEmployeeId, $otherUser, $otherToken] = $this->createEmployeeUser('sales visitor', 'Other');

        $payload = [
            'visit_date' => '2026-11-07',
            'organization_name' => 'مجموعه تست',
            'contact_type' => 'phone',
            'purpose' => 'پیگیری',
            'discussion' => 'مذاکره',
            'outcome' => 'تماس مجدد',
            'result' => 'neutral',
        ];

        $this->assertFalse($otherUser->can('daily_activity_reports.update_all'));
        $this->assertTrue($otherUser->can('daily_activity_reports.update_own'));
        $created = $this->withToken($ownerToken)
            ->postJson('/api/v1/daily-activity-reports', $payload)
            ->assertCreated();
        $id = DB::table('daily_activity_reports')->value('id');

        Auth::forgetGuards();

        $this->withToken($otherToken)
            ->putJson('/api/v1/daily-activity-reports/' . $id, [
                ...$payload,
                'edit_reason' => 'تلاش برای ویرایش گزارش دیگران',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_review_and_delete_active_and_expired_reports_from_central_cleanup(): void
    {
        [, , $adminToken] = $this->createEmployeeUser('admin', 'Cleanup');

        $created = $this->withToken($adminToken)
            ->postJson('/api/v1/daily-activity-reports', [
                'visit_date' => '2026-09-10',
                'organization_name' => 'گزارش قدیمی',
                'contact_type' => 'phone',
                'purpose' => 'پیگیری',
                'discussion' => 'گفت‌وگوی قدیمی',
                'outcome' => 'پایان مذاکره',
                'result' => 'neutral',
            ])
            ->assertCreated();

        $this->withToken($adminToken)
            ->postJson('/api/v1/daily-activity-reports', [
                'visit_date' => '2026-11-07',
                'organization_name' => 'گزارش فعال',
                'contact_type' => 'in_person',
                'purpose' => 'معرفی',
                'discussion' => 'گفت‌وگوی جدید',
                'outcome' => 'پیگیری',
                'result' => 'positive',
            ])
            ->assertCreated();

        $reportIds = DB::table('daily_activity_reports')->orderBy('id')->pluck('id')->all();
        $reportId = $reportIds[0];
        $activeReportId = $reportIds[1];
        $this->assertDatabaseHas('daily_activity_reports', ['id' => $reportId]);

        $this->withToken($adminToken)
            ->getJson('/api/v1/daily-activity-reports/archive')
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId])
            ->assertJsonFragment(['id' => $activeReportId]);

        Auth::forgetGuards();
        $this->withToken($adminToken)
            ->get('/api/v1/daily-activity-reports/export?archive=1')
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($adminToken)
            ->postJson('/api/v1/daily-activity-reports/archive/cleanup', [
                'report_ids' => $reportIds,
                'confirmation' => 'DELETE',
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseMissing('daily_activity_reports', ['id' => $reportId]);
        $this->assertDatabaseMissing('daily_activity_reports', ['id' => $activeReportId]);
        $this->assertDatabaseHas('daily_activity_report_cleanup_runs', [
            'deleted_count' => 2,
            'reason' => 'پاک‌سازی گزارش‌ها برای کاهش حجم دیتابیس',
        ]);
    }

    public function test_employee_can_delete_only_own_report_and_deletion_is_audited(): void
    {
        [, $owner, $ownerToken] = $this->createEmployeeUser('sales visitor', 'Owner');
        [, , $otherToken] = $this->createEmployeeUser('sales visitor', 'Other');

        $payload = [
            'visit_date' => '2026-11-07',
            'organization_name' => 'گزارش قابل حذف',
            'contact_type' => 'phone',
            'purpose' => 'پیگیری',
            'discussion' => 'شرح مذاکره',
            'outcome' => 'نتیجه مذاکره',
            'result' => 'neutral',
        ];

        $this->withToken($ownerToken)
            ->postJson('/api/v1/daily-activity-reports', $payload)
            ->assertCreated();
        $reportId = (int) DB::table('daily_activity_reports')->value('id');

        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->deleteJson('/api/v1/daily-activity-reports/' . $reportId)
            ->assertForbidden();
        $this->assertDatabaseHas('daily_activity_reports', ['id' => $reportId]);

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->deleteJson('/api/v1/daily-activity-reports/' . $reportId)
            ->assertOk()
            ->assertJsonPath('message', 'گزارش فعالیت با موفقیت حذف شد.');

        $this->assertDatabaseMissing('daily_activity_reports', ['id' => $reportId]);
        $this->assertDatabaseHas('daily_activity_report_cleanup_runs', [
            'user_id' => $owner->id,
            'deleted_count' => 1,
            'reason' => 'حذف گزارش از بخش مدیریت برای کاهش حجم گزارش‌ها',
        ]);
    }

    private function createEmployeeUser(string $role, string $suffix = ''): array
    {
        Role::findOrCreate($role, 'web');
        $now = now();
        $employeeId = DB::table('employees')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'EMP-' . Str::upper(Str::random(8)),
            'first_name' => $suffix === '' ? 'Test' : $suffix,
            'last_name' => 'Employee',
            'national_code' => Str::upper(Str::random(10)),
            'phone_number' => '09' . random_int(100000000, 999999999),
            'hire_date' => $now->toDateString(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $user = User::query()->create([
            'employee_id' => $employeeId,
            'login' => 'daily-report-' . Str::lower(Str::random(12)),
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $user->assignRole($role);

        return [$employeeId, $user, $user->createToken('daily-report-test')->plainTextToken];
    }
}
