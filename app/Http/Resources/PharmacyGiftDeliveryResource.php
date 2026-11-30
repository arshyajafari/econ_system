<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PharmacyGiftDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->loadMissing(['employee', 'customer', 'doctor', 'product', 'reviewer']);
        $doctorName = $this->doctor
            ? trim($this->doctor->first_name . ' ' . $this->doctor->last_name)
            : null;
        $centerName = $this->center_source === 'manual'
            ? $this->manual_center_name
            : ($this->center_type === 'doctor'
                ? ($this->doctor?->clinic_name ?: $doctorName)
                : $this->customer?->customer_name);

        return [
            'id' => $this->public_id,
            'employee' => [
                'id' => $this->employee?->public_id,
                'name' => $this->employee ? trim($this->employee->first_name . ' ' . $this->employee->last_name) : null,
            ],
            'center_type' => $this->center_type ?? 'pharmacy',
            'center_source' => $this->center_source ?? 'system',
            'center_name' => $centerName,
            'customer' => [
                'id' => $this->customer?->public_id,
                'name' => $this->customer?->customer_name,
            ],
            'doctor' => $this->doctor ? [
                'id' => $this->doctor->public_id,
                'name' => $doctorName,
                'clinic_name' => $this->doctor->clinic_name,
            ] : null,
            'manual_center_name' => $this->manual_center_name,
            'recipient_name' => $this->recipient_name,
            'recipient_role' => $this->recipient_role,
            'product' => [
                'id' => $this->product?->public_id,
                'code' => $this->product?->code,
                'title' => $this->product?->title,
            ],
            'quantity' => $this->quantity,
            'delivered_on' => ($this->delivered_on ?? $this->delivered_at)?->format('Y-m-d'),
            // Retained for old clients; new clients use delivered_on only.
            'delivered_at' => $this->delivered_at?->toISOString(),
            'description' => $this->description,
            'status' => $this->status,
            'reviewer' => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => trim(($this->reviewer->employee?->first_name ?? '') . ' ' . ($this->reviewer->employee?->last_name ?? '')),
            ] : null,
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
