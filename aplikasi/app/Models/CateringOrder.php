<?php

namespace App\Models;

use Database\Factories\CateringOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['mandor_id', 'service_date', 'meal_session', 'portions', 'status', 'delivery_address', 'delivery_map_url', 'delivery_phone'])]
#[Hidden(['delivery_address', 'delivery_map_url', 'delivery_phone'])]
class CateringOrder extends Model
{
    /** @use HasFactory<CateringOrderFactory> */
    use HasFactory;

    public const MEAL_SESSIONS = ['siang', 'sore'];

    public const SUBMITTED = 'submitted';

    public const FINALIZED = 'final';

    public const MAX_PORTIONS = 2147483647;

    /** @return BelongsTo<User, $this> */
    public function hasDeliveryDestination(): bool
    {
        return filled($this->delivery_address) && filled($this->delivery_map_url) && filled($this->delivery_phone);
    }

    public function mandor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mandor_id');
    }

    /** @return HasOne<CateringOrderDispatch, $this> */
    public function demoCash(): HasOne
    {
        return $this->hasOne(CateringDemoCashCollection::class, 'order_id');
    }

    public function demoInvoice(): HasOne
    {
        return $this->hasOne(CateringDemoInvoice::class, 'order_id');
    }

    public function dispatchRecord(): HasOne
    {
        return $this->hasOne(CateringOrderDispatch::class);
    }

    /** @return HasMany<CateringOrderPackageLine, $this> */
    public function packageLines(): HasMany
    {
        return $this->hasMany(CateringOrderPackageLine::class, 'order_id')->orderBy('id');
    }

    /** @return HasMany<CateringOrderAddition, $this> */
    public function additions(): HasMany
    {
        return $this->hasMany(CateringOrderAddition::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'service_date' => 'immutable_date',
            'portions' => 'integer',
            'final_version' => 'integer',
            'finalized_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
        ];
    }
}
