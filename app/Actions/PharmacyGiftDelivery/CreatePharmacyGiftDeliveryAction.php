<?php

namespace App\Actions\PharmacyGiftDelivery;

use App\Actions\ScientificVisitorInventory\AdjustScientificVisitorGiftUsageAction;
use App\Enums\CustomerType;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Doctor;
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

        // Accept the legacy pharmacy payload while all new clients send date-only center data.
        $centerType = $data['center_type'] ?? 'pharmacy';
        $centerSource = $data['center_source'] ?? 'system';
        $deliveredOn = $data['delivered_on'] ?? substr((string) ($data['delivered_at'] ?? ''), 0, 10);
        $customerPublicId = $centerType === 'pharmacy' && $centerSource === 'system' ? ($data['customer_id'] ?? null) : null;
        $doctorPublicId = $centerType === 'doctor' && $centerSource === 'system' ? ($data['doctor_id'] ?? null) : null;
        $manualCenterName = $centerSource === 'manual' ? trim((string) ($data['manual_center_name'] ?? '')) : null;
        $recipientName = trim((string) ($data['recipient_name'] ?? ''));
        $recipientRole = $data['recipient_role'] ?? null;

        $isLegacyPayload = !array_key_exists('center_type', $data);
        $operationId = trim((string) $data['client_operation_id']);
        $legacyRequestHash = $isLegacyPayload ? hash('sha256', json_encode([
            'employee_id' => $employee->public_id,
            'customer_id' => $data['customer_id'],
            'product_id' => $data['product_id'],
            'quantity' => (int) $data['quantity'],
            'delivered_at' => $data['delivered_at'],
            'description' => $data['description'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : null;
        $requestHash = hash('sha256', json_encode([
            'employee_id' => $employee->public_id,
            'center_type' => $centerType,
            'center_source' => $centerSource,
            'customer_id' => $customerPublicId,
            'doctor_id' => $doctorPublicId,
            'manual_center_name' => $manualCenterName,
            'recipient_name' => $recipientName,
            'recipient_role' => $recipientRole,
            'product_id' => $data['product_id'],
            'quantity' => (int) $data['quantity'],
            'delivered_on' => $deliveredOn,
            'description' => $data['description'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use (
            $data, $employee, $operationId, $requestHash, $legacyRequestHash, $centerType, $centerSource,
            $deliveredOn, $customerPublicId, $doctorPublicId, $manualCenterName,
            $recipientName, $recipientRole
        ) {
            $existing = PharmacyGiftDelivery::query()
                ->where('client_operation_id', $operationId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (!hash_equals((string) $existing->request_hash, $requestHash)
                    && ($legacyRequestHash === null || !hash_equals((string) $existing->request_hash, $legacyRequestHash))) {
                    throw new BusinessRuleException('شناسه عملیات قبلاً با اطلاعات متفاوت استفاده شده است.');
                }
                return $existing->fresh(['employee', 'customer', 'doctor', 'product']);
            }

            $customer = null;
            $doctor = null;
            if ($centerSource === 'system' && $centerType === 'pharmacy') {
                $customer = Customer::query()
                    ->where('public_id', $customerPublicId)
                    ->where('type', CustomerType::PHARMACY->value)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if (!$customer) {
                    throw new BusinessRuleException('داروخانه فعال موردنظر پیدا نشد.');
                }
            } elseif ($centerSource === 'system' && $centerType === 'doctor') {
                $doctor = Doctor::query()
                    ->where('public_id', $doctorPublicId)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if (!$doctor) {
                    throw new BusinessRuleException('پزشک فعال موردنظر پیدا نشد.');
                }
            } elseif ($centerSource !== 'manual' || $manualCenterName === '') {
                throw new BusinessRuleException('اطلاعات مرکز هدیه معتبر نیست.');
            }

            $product = Product::query()
                ->where('public_id', $data['product_id'])
                ->firstOrFail();

            $inventory = ScientificVisitorInventory::query()
                ->where('employee_id', $employee->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            // Re-check after acquiring the inventory lock to make retries safe under concurrency.
            $existing = PharmacyGiftDelivery::query()
                ->where('client_operation_id', $operationId)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (!hash_equals((string) $existing->request_hash, $requestHash)
                    && ($legacyRequestHash === null || !hash_equals((string) $existing->request_hash, $legacyRequestHash))) {
                    throw new BusinessRuleException('شناسه عملیات قبلاً با اطلاعات متفاوت استفاده شده است.');
                }
                return $existing->fresh(['employee', 'customer', 'doctor', 'product']);
            }

            $quantity = (int) $data['quantity'];
            if (!$inventory || $inventory->available_quantity < $quantity) {
                throw new BusinessRuleException('موجودی تخصیص‌یافته این محصول برای درخواست هدیه کافی نیست.');
            }

            // Reserve immediately so concurrent requests cannot overspend this employee's allocation.
            app(AdjustScientificVisitorGiftUsageAction::class)->execute($inventory, $quantity);

            return PharmacyGiftDelivery::query()->create([
                'employee_id' => $employee->id,
                'customer_id' => $customer?->id,
                'doctor_id' => $doctor?->id,
                'center_type' => $centerType,
                'center_source' => $centerSource,
                'manual_center_name' => $manualCenterName ?: null,
                'recipient_name' => $recipientName,
                'recipient_role' => $recipientRole,
                'product_id' => $product->id,
                'scientific_visitor_inventory_id' => $inventory->id,
                'quantity' => $quantity,
                // Keep delivered_at populated for legacy integrations; delivered_on is authoritative.
                'delivered_at' => $deliveredOn . ' 00:00:00',
                'delivered_on' => $deliveredOn,
                'description' => $data['description'] ?? null,
                'client_operation_id' => $operationId,
                'request_hash' => $requestHash,
                'status' => PharmacyGiftDelivery::STATUS_PENDING,
            ])->fresh(['employee', 'customer', 'doctor', 'product']);
        });
    }
}
