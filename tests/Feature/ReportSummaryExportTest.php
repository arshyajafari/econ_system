<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReportSummaryExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_report_permission_can_download_filtered_summary_excel(): void
    {
        $user = $this->createUserWithPermissions(['reports.view', 'dashboard.view']);
        $token = $user->createToken('report-export-test')->plainTextToken;

        Excel::fake();

        $this->withToken($token)
            ->get('/api/v1/reports/summary/export?from=2026-11-01&to=2026-11-30')
            ->assertOk();

        Excel::assertDownloaded(
            'report-summary-2026-11-01-to-2026-11-30.xlsx'
        );
    }

    public function test_user_without_report_permission_cannot_download_summary_excel(): void
    {
        $user = $this->createUserWithPermissions(['dashboard.view']);
        $token = $user->createToken('report-export-denied-test')->plainTextToken;

        $this->withToken($token)
            ->get('/api/v1/reports/summary/export?from=2026-11-01&to=2026-11-30')
            ->assertForbidden();
    }

    /**
     * @param array<int, string> $permissionNames
     */
    private function createUserWithPermissions(array $permissionNames): User
    {
        $now = now();
        $employeeId = DB::table('employees')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'EMP-' . Str::upper(Str::random(8)),
            'first_name' => 'Report',
            'last_name' => 'Export',
            'national_code' => Str::upper(Str::random(10)),
            'phone_number' => '09' . random_int(100000000, 999999999),
            'hire_date' => $now->toDateString(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $user = User::query()->create([
            'employee_id' => $employeeId,
            'login' => 'report-export-' . Str::lower(Str::random(12)),
            'password' => 'test-password',
            'status' => 'active',
        ]);

        $permissions = collect($permissionNames)
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        $user->givePermissionTo($permissions);

        return $user;
    }
}
