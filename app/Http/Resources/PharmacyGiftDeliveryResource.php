<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PharmacyGiftDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->loadMissing(['employee', 'customer', 'product', 'reviewer']);
        return [
            'id' => $this->public_id,
            'employee' => [
                'id' => $this->employee?->public_id,
                'name' => $this->employee ? trim($this->employee->first_name . ' ' . $this->employee->last_name) : null,
            ],
            'customer' => [
                'id' => $this->customer?->public_id,
                'name' => $this->customer?->customer_name,
            ],
            'product' => [
                'id' => $this->product?->public_id,
                'code' => $this->product?->code,
                'title' => $this->product?->title,
            ],
            'quantity' => $this->quantity,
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
