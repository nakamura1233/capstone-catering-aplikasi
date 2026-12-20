<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringDeliveryReview extends Model
{
    public const CHECKED = 'checked';

    public const FOLLOW_UP = 'follow_up';

    public $timestamps = false;

    protected $fillable = ['receipt_id', 'reviewed_by', 'outcome', 'notes', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
