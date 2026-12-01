<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ReportSummaryExport implements FromArray, WithHeadings, ShouldAutoSize
{
    public function __construct(private readonly array $report)
    {
    }

    public function headings(): array
    {
        return ['بخش', 'عنوان', 'مقدار', 'تعداد', 'مبلغ', 'کد محصول'];
    }

    public function array(): array
    {
        $rows = [
            ['بازه گزارش', 'از تاریخ', $this->report['period']['from'], null, null, null],
            ['بازه گزارش', 'تا تاریخ', $this->report['period']['to'], null, null, null],
            ['فروش', 'جمع قبل از تخفیف', null, null, $this->report['sales']['subtotal'], null],
            ['فروش', 'تخفیف', null, null, $this->report['sales']['discount'], null],
            ['فروش', 'مالیات', null, null, $this->report['sales']['tax'], null],
            ['فروش', 'فروش نهایی', null, $this->report['sales']['invoice_count'], $this->report['sales']['total'], null],
            ['پرداخت‌ها', 'مبلغ واریزی ثبت‌شده', null, $this->report['payments']['recorded_count'], $this->report['payments']['recorded_total'], null],
            ['پرداخت‌ها', 'پرداخت تأییدشده', null, $this->report['payments']['count'], $this->report['payments']['total'], null],
            ['پرداخت‌ها', 'پرداخت در انتظار تأیید', null, $this->report['payments']['pending_count'], $this->report['payments']['pending_total'], null],
            ['سفارش‌ها', 'کل سفارش‌ها', $this->report['orders']['total'], null, null, null],
            ['سفارش‌ها', 'سفارش تکمیل‌شده', $this->report['orders']['completed'], null, null, null],
            ['مرجوعی‌ها', 'تعداد مرجوعی تکمیل‌شده', $this->report['returns']['count'], null, null, null],
            ['مرجوعی‌ها', 'مبلغ اعتبار مرجوعی', null, null, $this->report['returns']['amount'], null],
            ['مانده حساب', 'بدهکار', null, null, $this->report['receivables']['debit'], null],
            ['مانده حساب', 'بستانکار / اعتبار', null, null, $this->report['receivables']['credit'], null],
            ['مانده حساب', 'مانده خالص', null, null, $this->report['receivables']['total'], null],
        ];

        foreach ($this->report['top_products'] as $product) {
            $rows[] = [
                'پرفروش‌ترین محصولات',
                $product['title'],
                $product['quantity'],
                null,
                $product['total_amount'],
                $product['code'],
            ];
        }

        return $rows;
    }
}
