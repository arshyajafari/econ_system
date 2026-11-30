<?php

namespace App\Exports;

use App\Models\PharmacyGiftDelivery;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PharmacyGiftDeliveriesExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private readonly ?int $employeeId = null)
    {
    }

    public function query(): Builder
    {
        return PharmacyGiftDelivery::query()
            ->with(['employee', 'customer', 'doctor', 'product', 'reviewer.employee'])
            ->when($this->employeeId !== null, fn (Builder $query) => $query->where('employee_id', $this->employeeId))
            ->orderByDesc('delivered_on')
            ->orderByDesc('id');
    }

    public function headings(): array
    {
        return [
            'تاریخ تحویل', 'نوع مرکز', 'منبع ثبت مرکز', 'نام مرکز', 'پزشک مرتبط',
            'نام گیرنده', 'سمت گیرنده', 'کارمند ثبت‌کننده',
            'محصول', 'کد محصول', 'تعداد', 'وضعیت', 'توضیحات',
            'بررسی‌کننده', 'تاریخ بررسی', 'یادداشت بررسی',
        ];
    }

    public function map($delivery): array
    {
        $centerType = $delivery->center_type ?? 'pharmacy';
        $centerSource = $delivery->center_source ?? 'system';
        $centerName = $centerSource === 'manual'
            ? $delivery->manual_center_name
            : ($centerType === 'doctor'
                ? ($delivery->doctor?->clinic_name ?: trim(($delivery->doctor?->first_name ?? '') . ' ' . ($delivery->doctor?->last_name ?? '')))
                : $delivery->customer?->customer_name);
        $employeeName = trim(($delivery->employee?->first_name ?? '') . ' ' . ($delivery->employee?->last_name ?? ''));
        $reviewerName = trim(($delivery->reviewer?->employee?->first_name ?? '') . ' ' . ($delivery->reviewer?->employee?->last_name ?? ''));
        $roles = [
            'doctor' => 'پزشک',
            'secretary' => 'منشی',
            'pharmacy_manager' => 'مسئول داروخانه',
            'pharmacy_staff' => 'پرسنل داروخانه',
            'other' => 'سایر',
        ];

        return [
            ($delivery->delivered_on ?? $delivery->delivered_at)?->format('Y-m-d'),
            $centerType === 'doctor' ? 'مطب / پزشک' : 'داروخانه',
            $centerSource === 'manual' ? 'دستی' : 'فهرست سیستم',
            $centerName,
            $delivery->doctor ? trim($delivery->doctor->first_name . ' ' . $delivery->doctor->last_name) : null,
            $delivery->recipient_name,
            $roles[$delivery->recipient_role] ?? $delivery->recipient_role,
            $employeeName,
            $delivery->product?->title,
            $delivery->product?->code,
            $delivery->quantity,
            match ($delivery->status) {
                'approved' => 'تأیید شده',
                'rejected' => 'رد شده',
                default => 'در انتظار تأیید',
            },
            $delivery->description,
            $reviewerName,
            $delivery->reviewed_at?->format('Y-m-d H:i'),
            $delivery->review_note,
        ];
    }
}
