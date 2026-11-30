<?php

namespace App\Actions\PharmacyGiftDelivery;

use App\Exceptions\BusinessRuleException;
use App\Models\PharmacyGiftDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewPharmacyGiftDeliveryAction
{
    public function approve(PharmacyGiftDelivery $delivery, User $admin): PharmacyGiftDelivery
    {
        return DB::transaction(function () use ($delivery, $admin) {
            $locked = PharmacyGiftDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PharmacyGiftDelivery::STATUS_PENDING) {
                throw new BusinessRuleException('این درخواست قبلاً بررسی شده است.');
            }

            $locked->status = PharmacyGiftDelivery::STATUS_APPROVED;
            $locked->reviewed_by_user_id = $admin->id;
            $locked->reviewed_at = now();
            $locked->review_note = null;
            $locked->save();

            return $locked->fresh(['employee', 'customer', 'product', 'reviewer.employee']);
        });
    }

    public function reject(PharmacyGiftDelivery $delivery, User $admin, ?string $note = null): PharmacyGiftDelivery
    {
        return DB::transaction(function () use ($delivery, $admin, $note) {
            $locked = PharmacyGiftDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PharmacyGiftDelivery::STATUS_PENDING) {
                throw new BusinessRuleException('این درخواست قبلاً بررسی شده است.');
            }

            $inventory = $locked->inventory()->lockForUpdate()->first();
            $quantity = (int) $locked->quantity;
            if (!$inventory || (int) $inventory->used_quantity < $quantity) {
                throw new BusinessRuleException('رزرو موجودی این درخواست با سوابق انبار سازگار نیست؛ رد درخواست متوقف شد.');
            }

            $transfers = DB::table('scientific_visitor_inventory_transfers')
                ->where('scientific_visitor_inventory_id', $inventory->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();
            $trackedGift = (int) $transfers->sum('gift_used_quantity');
            $trackedSample = (int) $transfers->sum('used_quantity');
            $isFullyTracked = $trackedGift + $trackedSample === (int) $inventory->used_quantity;

            if ($isFullyTracked && $trackedGift >= $quantity) {
                $remaining = $quantity;
                foreach ($transfers as $transfer) {
                    $giftUsed = (int) $transfer->gift_used_quantity;
                    if ($giftUsed <= 0) {
                        continue;
                    }
                    $released = min($remaining, $giftUsed);
                    DB::table('scientific_visitor_inventory_transfers')
                        ->where('id', $transfer->id)
                        ->update([
                            'gift_used_quantity' => $giftUsed - $released,
                            'updated_at' => now(),
                        ]);
                    $remaining -= $released;
                    if ($remaining === 0) {
                        break;
                    }
                }
                if ($remaining !== 0) {
                    throw new BusinessRuleException('آزادسازی رزرو هدیه از بچ‌های انبار کامل نشد.');
                }
            } elseif ($trackedGift !== 0 && $isFullyTracked) {
                throw new BusinessRuleException('مقدار رزروشده با جزئیات بچ‌های انبار سازگار نیست.');
            }

            $inventory->used_quantity = (int) $inventory->used_quantity - $quantity;
            $inventory->save();

            $locked->status = PharmacyGiftDelivery::STATUS_REJECTED;
            $locked->reviewed_by_user_id = $admin->id;
            $locked->reviewed_at = now();
            $locked->review_note = $note;
            $locked->save();

            return $locked->fresh(['employee', 'customer', 'product', 'reviewer.employee']);
        });
    }
}
