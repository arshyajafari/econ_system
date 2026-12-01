<?php

namespace App\Http\Requests\PharmacyGiftDelivery;

use App\Http\Requests\CrudRequest;
use Illuminate\Validation\Rule;

class StorePharmacyGiftDeliveryRequest extends CrudRequest
{
    public function rules(): array
    {
        $centerType = $this->input('center_type', 'pharmacy');
        $centerSource = $this->input('center_source', 'system');

        return [
            'center_type' => ['nullable', Rule::in(['pharmacy', 'doctor'])],
            'center_source' => ['nullable', Rule::in(['system', 'manual'])],
            'customer_id' => [
                Rule::requiredIf($centerType === 'pharmacy' && $centerSource === 'system'),
                Rule::prohibitedIf($centerType !== 'pharmacy' || $centerSource !== 'system'),
                'nullable', 'string', 'exists:customers,public_id',
            ],
            'doctor_id' => [
                Rule::requiredIf($centerType === 'doctor' && $centerSource === 'system'),
                Rule::prohibitedIf($centerType !== 'doctor' || $centerSource !== 'system'),
                'nullable', 'string', 'exists:doctors,public_id',
            ],
            'manual_center_name' => [
                Rule::requiredIf($centerSource === 'manual'),
                Rule::prohibitedIf($centerSource !== 'manual'),
                'nullable', 'string', 'max:255',
            ],
            'recipient_name' => [
                Rule::requiredIf($this->has('center_type')),
                'nullable', 'string', 'max:160',
            ],
            'recipient_role' => [
                Rule::requiredIf($this->has('center_type')),
                'nullable', Rule::in(['doctor', 'secretary', 'pharmacy_manager', 'pharmacy_staff', 'other']),
            ],
            'product_id' => ['required', 'string', 'exists:products,public_id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'delivered_on' => ['required_without:delivered_at', 'nullable', 'date_format:Y-m-d'],
            'delivered_at' => ['required_without:delivered_on', 'nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_operation_id' => ['required', 'string', 'max:64'],
        ];
    }
}
