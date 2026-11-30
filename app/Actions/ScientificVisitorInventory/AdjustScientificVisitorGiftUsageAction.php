<?php

namespace App\Actions\ScientificVisitorInventory;

use App\Exceptions\BusinessRuleException;
use App\Models\ScientificVisitorInventory;
use Illuminate\Support\Facades\DB;

class AdjustScientificVisitorGiftUsageAction
{
    /**
     * Consume gift quantities without mixing them with visit-sample usage.
     * The caller must hold a transaction and lock the aggregate inventory row.
     */
    public function execute(ScientificVisitorInventory $inventory, int $quantity): void
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('تعداد هدیه باید بیشتر از صفر باشد.');
        }

        $currentUsed = (int) $inventory->used_quantity;
        if ($currentUsed + $quantity > (int) $inventory->received_quantity) {
            throw new BusinessRuleException('موجودی تخصیص‌یافته برای تحویل هدیه کافی نیست.');
        }

        $transfers = DB::table('scientific_visitor_inventory_transfers')
            ->where('scientific_visitor_inventory_id', $inventory->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $activeTransferred = (int) $transfers->sum(
            fn ($transfer) => (int) $transfer->quantity - (int) $transfer->returned_quantity
        );
        $allocatedUsed = (int) $transfers->sum('used_quantity')
            + (int) $transfers->sum('gift_used_quantity');
        $isFullyTracked = $activeTransferred === (int) $inventory->received_quantity
            && $allocatedUsed === $currentUsed;

        if ($isFullyTracked && $transfers->isNotEmpty()) {
            $remaining = $quantity;

            foreach ($transfers as $transfer) {
                $active = (int) $transfer->quantity - (int) $transfer->returned_quantity;
                $sampleUsed = (int) $transfer->used_quantity;
                $giftUsed = (int) $transfer->gift_used_quantity;
                $capacity = $active - $sampleUsed - $giftUsed;
                if ($capacity <= 0) {
                    continue;
                }

                $allocated = min($remaining, $capacity);
                DB::table('scientific_visitor_inventory_transfers')
                    ->where('id', $transfer->id)
                    ->update([
                        'gift_used_quantity' => $giftUsed + $allocated,
                        'updated_at' => now(),
                    ]);

                $remaining -= $allocated;
                if ($remaining === 0) {
                    break;
                }
            }

            if ($remaining !== 0) {
                throw new BusinessRuleException('ردیابی بچ‌های موجودی برای ثبت هدیه کافی نیست؛ عملیات انجام نشد.');
            }
        }

        $inventory->used_quantity = $currentUsed + $quantity;
        $inventory->save();
    }
}
