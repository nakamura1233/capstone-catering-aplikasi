<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CateringOrderDispatch extends Model
{
    public $timestamps = false;

    protected $fillable = ['catering_order_id', 'publication_id', 'dispatched_by', 'reference_portions', 'reference_version', 'carried_portions', 'package_snapshot'];

    protected function casts(): array
    {
        return ['reference_portions' => 'integer', 'carried_portions' => 'integer', 'package_snapshot' => 'array'];
    }

    public function quantitiesMatch(): bool
    {
        if ($this->receipt === null) {
            return false;
        }
        if ($this->package_snapshot !== null) {
            // Untuk pesanan paket, total yang sama tidak menggantikan pemeriksaan tiap jenis.
            foreach ($this->package_snapshot as $package) {
                $received = $this->receipt->received_packages[$package['package_id']] ?? null;
                if ($received !== $package['portions'] || $received !== $package['carried_portions']) {
                    return false;
                }
            }

            return $this->package_snapshot !== [];
        }

        return $this->reference_portions === $this->carried_portions
            && $this->carried_portions === $this->receipt->received_portions;
    }

    public function shortfallPackages(): ?array
    {
        if ($this->receipt?->received_packages === null) {
            return null;
        }

        $shortfall = [];
        foreach ($this->package_snapshot as $package) {
            // Hitung dari acuan awal, termasuk paket yang tidak sempat dibawa.
            $missing = $package['portions'] - $this->receipt->received_packages[$package['package_id']];
            if ($missing > 0) {
                $shortfall[] = [
                    'package_id' => $package['package_id'],
                    'name' => $package['name'],
                    'contents' => $package['contents'],
                    'portions' => $missing,
                ];
            }
        }

        return $shortfall;
    }

    public function progressLabel(bool $includeRecipientDiscrepancy = false): string
    {
        if ($this->receipt === null) {
            return 'Sedang diantar';
        }

        $outcome = $this->receipt->review?->outcome;
        if ($this->receipt->received_packages !== null) {
            if ($this->receipt->shortfallClosure !== null) {
                return 'Selesai · sisa ditutup';
            }
            if ($this->receipt->supplement !== null) {
                return $this->receipt->supplement->received_at === null ? 'Menunggu susulan' : 'Kiriman lengkap · susulan sampai';
            }
            if (! $this->quantitiesMatch()) {
                return 'Ada paket kurang';
            }
            if ($outcome === null) {
                return 'Kiriman lengkap';
            }
        }
        if ($includeRecipientDiscrepancy && $this->receipt->needsFollowUp()) {
            return $this->receipt->shortfallClosure !== null && ! $this->receipt->hasRecipientDiscrepancy()
                ? 'Selesai · sisa ditutup'
                : 'Selesai · perlu tindak lanjut';
        }

        return match ($outcome) {
            CateringDeliveryReview::CHECKED => 'Selesai · sudah diperiksa',
            CateringDeliveryReview::FOLLOW_UP => 'Selesai · perlu tindak lanjut',
            default => 'Selesai · menunggu pemeriksaan Admin',
        };
    }

    /** @return BelongsTo<CateringOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(CateringOrder::class, 'catering_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /** @return HasOne<CateringDeliveryReceipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(CateringDeliveryReceipt::class, 'dispatch_id');
    }

    /** @return BelongsTo<CateringRecapPublication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(CateringRecapPublication::class, 'publication_id');
    }
}
