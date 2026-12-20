<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringRecipientConfirmation extends Model
{
    public $timestamps = false;

    protected $fillable = ['receipt_id', 'recorded_by', 'recipient_label', 'confirmed_portions', 'source_note', 'recorded_at'];

    protected function casts(): array
    {
        return ['confirmed_portions' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
