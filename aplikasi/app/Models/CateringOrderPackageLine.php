<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CateringOrderPackageLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'package_id', 'name', 'contents', 'unit_price', 'photo_path', 'portions'];

    protected $hidden = ['photo_path'];

    /** @return BelongsTo<CateringOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(CateringOrder::class, 'order_id');
    }

    /** @return BelongsTo<CateringDailyPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(CateringDailyPackage::class, 'package_id');
    }

    protected function casts(): array
    {
        return ['unit_price' => 'integer', 'portions' => 'integer'];
    }

    public function subtotal(): int
    {
        return $this->unit_price * $this->portions;
    }
}
