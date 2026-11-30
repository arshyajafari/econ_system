<?php

namespace App\Models;

use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyGiftDelivery extends BaseModel
{
    use HasPublicId;

    protected $fillable = [
        'employee_id',
        'customer_id',
        'product_id',
        'scientific_visitor_inventory_id',
        'quantity',
        'delivered_at',
        'description',
        'client_operation_id',
        'request_hash',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'delivered_at' => 'immutable_datetime',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }
    public function inventory(): BelongsTo { return $this->belongsTo(ScientificVisitorInventory::class, 'scientific_visitor_inventory_id'); }
}
