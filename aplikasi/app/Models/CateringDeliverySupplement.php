<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringDeliverySupplement extends Model
{
    public $timestamps = false;

    protected $fillable = ['receipt_id', 'courier_id', 'assigned_by', 'portions', 'packages', 'assigned_at'];

    protected function casts(): array
    {
        return ['portions' => 'integer', 'packages' => 'array', 'assigned_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CateringDeliveryReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CateringDeliveryReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
