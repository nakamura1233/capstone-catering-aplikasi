<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringKitchenProgress extends Model
{
    public const STATUS_COOKING = 'cooking';

    public const STATUS_READY = 'ready';

    public $timestamps = false;

    protected $table = 'catering_kitchen_progress';

    protected $fillable = ['publication_id', 'status', 'started_by', 'started_at', 'ready_by', 'ready_at', 'notes'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CateringRecapPublication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(CateringRecapPublication::class, 'publication_id');
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return BelongsTo<User, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_by');
    }
}
