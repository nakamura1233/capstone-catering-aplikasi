<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CateringDeliveryReceipt extends Model
{
    public $timestamps = false;

    protected $fillable = ['dispatch_id', 'recorded_by', 'received_portions', 'received_packages', 'discrepancy_note', 'photo_path', 'recorded_at'];

    /** @return BelongsTo<CateringOrderDispatch, $this> */
    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(CateringOrderDispatch::class, 'dispatch_id');
    }

    /** @return HasOne<CateringDeliveryReview, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(CateringDeliveryReview::class, 'receipt_id');
    }

    /** @return HasOne<CateringRecipientConfirmation, $this> */
    public function recipientConfirmation(): HasOne
    {
        return $this->hasOne(CateringRecipientConfirmation::class, 'receipt_id');
    }

    /** @return HasOne<CateringPackageAcceptance, $this> */
    public function packageAcceptance(): HasOne
    {
        return $this->hasOne(CateringPackageAcceptance::class, 'receipt_id');
    }

    /** @return HasOne<CateringDeliveryClarification, $this> */
    public function clarification(): HasOne
    {
        return $this->hasOne(CateringDeliveryClarification::class, 'receipt_id');
    }

    /** @return HasOne<CateringDeliverySupplement, $this> */
    public function supplement(): HasOne
    {
        return $this->hasOne(CateringDeliverySupplement::class, 'receipt_id');
    }

    /** @return HasOne<CateringDeliveryShortfallClosure, $this> */
    public function shortfallClosure(): HasOne
    {
        return $this->hasOne(CateringDeliveryShortfallClosure::class, 'receipt_id');
    }

    public function canDecideShortfall(int $referencePortions): bool
    {
        return $this->received_portions < $referencePortions
            // Kekurangan paket sudah terukur saat dicatat sampai; pemeriksaan terpisah bersifat opsional.
            && ($this->received_packages !== null || ($this->needsFollowUp() && $this->clarification !== null))
            && ! $this->hasRecipientDiscrepancy()
            && $this->supplement === null
            && $this->shortfallClosure === null;
    }

    public function needsFollowUp(): bool
    {
        return match ($this->review?->outcome) {
            CateringDeliveryReview::FOLLOW_UP => true,
            CateringDeliveryReview::CHECKED => $this->hasRecipientDiscrepancy(),
            default => false,
        };
    }

    public function hasRecipientDiscrepancy(): bool
    {
        return $this->recipientConfirmation !== null
            && $this->recipientConfirmation->confirmed_portions !== $this->received_portions;
    }

    protected function casts(): array
    {
        return ['received_portions' => 'integer', 'received_packages' => 'array', 'recorded_at' => 'immutable_datetime'];
    }
}
