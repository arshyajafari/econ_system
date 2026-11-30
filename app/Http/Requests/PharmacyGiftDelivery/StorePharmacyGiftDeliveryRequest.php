<?php

namespace App\Http\Requests\PharmacyGiftDelivery;

use App\Http\Requests\CrudRequest;

class StorePharmacyGiftDeliveryRequest extends CrudRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'string', 'exists:customers,public_id'],
            'product_id' => ['required', 'string', 'exists:products,public_id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'delivered_at' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_operation_id' => ['required', 'string', 'max:64'],
        ];
    }
}
