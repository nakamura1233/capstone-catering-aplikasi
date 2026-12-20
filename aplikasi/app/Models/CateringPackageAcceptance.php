<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringPackageAcceptance extends Model
{
    public $timestamps = false;

    public const PHOTOS = 'photos';

    public const RECIPIENT_REFERENCE = 'recipient_reference';

    protected $fillable = ['receipt_id', 'recorded_by', 'evidence_method', 'recipient_label', 'source_note', 'packages', 'recorded_at'];

    protected function casts(): array
    {
        return ['packages' => 'array', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
