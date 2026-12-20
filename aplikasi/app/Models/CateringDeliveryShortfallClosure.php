<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringDeliveryShortfallClosure extends Model
{
    public $timestamps = false;

    protected $fillable = ['receipt_id', 'closed_by', 'portions', 'packages', 'reason', 'closed_at'];

    protected function casts(): array
    {
        return ['portions' => 'integer', 'packages' => 'array', 'closed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
