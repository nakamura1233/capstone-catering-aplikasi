<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringDemoCashCollection extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'courier_id', 'amount', 'collected_at', 'payment_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'collected_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CateringOrder::class, 'order_id');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
