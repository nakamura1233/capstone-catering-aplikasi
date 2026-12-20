<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringRecapUse extends Model
{
    public $timestamps = false;

    protected $fillable = ['publication_id', 'recorded_by', 'used_at', 'recorded_at', 'confirmation'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
