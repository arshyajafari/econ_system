<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReportSummaryExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_report_permission_can_download_filtered_summary_excel(): void
    {
        $permission = Permission::findOrCreate('reports.view', 'web');
        $dashboardPermission = Permission::findOrCreate('dashboard.view', 'web');
        $user = User::query()->create([
            'login' => 'report-export-' . Str::lower(Str::random(12)),
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $user->givePermissionTo([$permission, $dashboardPermission]);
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
        $user = User::query()->create([
            'login' => 'report-export-denied-' . Str::lower(Str::random(12)),
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $token = $user->createToken('report-export-denied-test')->plainTextToken;

        $this->withToken($token)
            ->get('/api/v1/reports/summary/export?from=2026-11-01&to=2026-11-30')
            ->assertForbidden();
    }
}
