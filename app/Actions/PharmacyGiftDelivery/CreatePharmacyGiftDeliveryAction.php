<?php

namespace App\Actions\PharmacyGiftDelivery;

use App\Actions\ScientificVisitorInventory\AdjustScientificVisitorGiftUsageAction;
use App\Enums\CustomerType;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\PharmacyGiftDelivery;
use App\Models\Product;
use App\Models\ScientificVisitorInventory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreatePharmacyGiftDeliveryAction
{
    public function execute(array $data, User $user): PharmacyGiftDelivery
    {
        $employee = $user->employee;
        if (!$employee) {
            throw new BusinessRuleException('کاربر فعلی به کارمند متصل نیست.');
        }

        $operationId = trim((string) $data['client_operation_id']);
        $requestHash = hash('sha256', json_encode([
            'employee_id' => $employee->public_id,
            'customer_id' => $data['customer_id'],
            'product_id' => $data['product_id'],
            'quantity' => (int) $data['quantity'],
            'delivered_at' => $data['delivered_at'],
            'description' => $data['description'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($data, $employee, $operationId, $requestHash) {
            $existing = PharmacyGiftDelivery::query()
                ->where('client_operation_id', $operationId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (!hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BusinessRuleException('شناسه عملیات قبلاً با اطلاعات متفاوت استفاده شده است.');
                }
                return $existing->fresh(['employee', 'customer', 'product']);
            }

            $customer = Customer::query()
                ->where('public_id', $data['customer_id'])
                ->where('type', CustomerType::PHARMACY->value)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$customer) {
                throw new BusinessRuleException('داروخانه فعال موردنظر پیدا نشد.');
            }

            $product = Product::query()
                ->where('public_id', $data['product_id'])
                ->firstOrFail();

            $inventory = ScientificVisitorInventory::query()
                ->where('employee_id', $employee->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            // Re-check after acquiring the inventory lock. A concurrent retry with the same
            // operation id may have completed while this request was waiting for the lock.
            $existing = PharmacyGiftDelivery::query()
                ->where('client_operation_id', $operationId)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (!hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BusinessRuleException('شناسه عملیات قبلاً با اطلاعات متفاوت استفاده شده است.');
                }
                return $existing->fresh(['employee', 'customer', 'product']);
            }

            $quantity = (int) $data['quantity'];
            if (!$inventory || $inventory->available_quantity < $quantity) {
                throw new BusinessRuleException('موجودی تخصیص‌یافته این محصول برای درخواست هدیه کافی نیست.');
            }

            // Reserve immediately so concurrent requests cannot overspend this employee's allocation.
            app(AdjustScientificVisitorGiftUsageAction::class)->execute($inventory, $quantity);

            return PharmacyGiftDelivery::query()->create([
                'employee_id' => $employee->id,
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'scientific_visitor_inventory_id' => $inventory->id,
                'quantity' => $quantity,
                'delivered_at' => $data['delivered_at'],
                'description' => $data['description'] ?? null,
                'client_operation_id' => $operationId,
                'request_hash' => $requestHash,
                'status' => PharmacyGiftDelivery::STATUS_PENDING,
            ])->fresh(['employee', 'customer', 'product']);
        });
    }
}
