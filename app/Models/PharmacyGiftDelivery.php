<?php

namespace App\Models;

use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyGiftDelivery extends BaseModel
{
    use HasPublicId;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'employee_id', 'customer_id', 'doctor_id', 'center_type', 'center_source',
        'manual_center_name', 'recipient_name', 'recipient_role',
        'product_id', 'scientific_visitor_inventory_id', 'quantity',
        'delivered_at', 'delivered_on', 'description', 'client_operation_id', 'request_hash',
        'status', 'reviewed_by_user_id', 'reviewed_at', 'review_note',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'delivered_at' => 'immutable_datetime',
        'delivered_on' => 'immutable_date',
        'reviewed_at' => 'immutable_datetime',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class)->withTrashed(); }
    public function doctor(): BelongsTo { return $this->belongsTo(Doctor::class)->withTrashed(); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }
    public function inventory(): BelongsTo { return $this->belongsTo(ScientificVisitorInventory::class, 'scientific_visitor_inventory_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by_user_id'); }
}
