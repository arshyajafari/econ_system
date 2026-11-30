<?php

namespace App\\Http\\Controllers\\Api;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Resources\\EmployeeLocationResource;
use App\\Models\\Employee;
use App\\Models\\EmployeeLocation;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Carbon;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

class EmployeeDailyLocationCheckinController extends Controller
{
    public function me(Request $request)
    {
        $employee = $this->employeeFor($request);
        $today = Carbon::now(config('app.timezone', 'Asia/Tehran'));

        $checkin = EmployeeLocation::query()
            ->where('employee_id', $employee->id)
            ->where('source', 'daily_checkin')
            ->whereBetween('captured_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->with('employee')
            ->latest('captured_at')
            ->first();

        return response()->json([
            'data' => $checkin ? (new EmployeeLocationResource($checkin))->resolve($request) : null,
        ]);
    }

    public function store(Request $request)
    {
        $employee = $this->employeeFor($request);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'client_operation_id' => ['required', 'uuid', 'max:64'],
        ]);

        $timezone = config('app.timezone', 'Asia/Tehran');
        $now = Carbon::now($timezone);
        $checkin = DB::transaction(function () use ($employee, $data, $now) {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            $replayed = EmployeeLocation::query()
                ->where('client_operation_id', $data['client_operation_id'])
                ->first();

            if ($replayed) {
                if ((int) $replayed->employee_id !== (int) $employee->id
                    || $replayed->source !== 'daily_checkin') {
                    throw ValidationException::withMessages([
                        'client_operation_id' => ['شناسه این عملیات قبلاً برای اطلاعات دیگری استفاده شده است.'],
                    ]);
                }

                return $replayed->load('employee');
            }

            $start = $now->copy()->startOfDay();
            $end = $now->copy()->endOfDay();
            $existing = EmployeeLocation::query()
                ->where('employee_id', $employee->id)
                ->where('source', 'daily_checkin')
                ->whereBetween('captured_at', [$start, $end])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing->load('employee');
            }

            return EmployeeLocation::query()->create([
                'employee_id' => $employee->id,
                'work_session_id' => null,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'accuracy' => $data['accuracy'] ?? null,
                'source' => 'daily_checkin',
                'captured_at' => $now,
                'client_operation_id' => $data['client_operation_id'],
            ])->load('employee');
        }, 3);

        $status = $checkin->wasRecentlyCreated ? 201 : 200;

        return response()->json([
            'data' => (new EmployeeLocationResource($checkin))->resolve($request),
        ], $status);
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $query = EmployeeLocation::query()
            ->where('source', 'daily_checkin')
            ->with('employee')
            ->orderByDesc('captured_at')
            ->orderByDesc('id');

        return EmployeeLocationResource::collection($query->get());
    }

    private function employeeFor(Request $request): Employee
    {
        abort_unless(!$request->user()->hasRole('accountant'), 403);

        $employee = $request->user()->employee;
        abort_unless($employee && $employee->status->value === 'active', 422, 'کاربر به کارمند فعال متصل نیست.');

        return $employee;
    }
}
