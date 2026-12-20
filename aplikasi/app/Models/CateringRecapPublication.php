<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CateringRecapPublication extends Model
{
    public $timestamps = false;

    protected $fillable = ['service_date', 'meal_session', 'version', 'total_portions', 'snapshot', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'total_portions' => 'integer',
            'snapshot' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** @return HasOne<CateringRecapUse, $this> */
    public function firstUse(): HasOne
    {
        return $this->hasOne(CateringRecapUse::class, 'publication_id');
    }

    /** @return HasOne<CateringKitchenProgress, $this> */
    public function kitchenProgress(): HasOne
    {
        return $this->hasOne(CateringKitchenProgress::class, 'publication_id');
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
