<?php

namespace App\Domain\Orders;

use App\Models\CateringDeliverySupplement;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CateringDeliverySupplements
{
    public function schedule(User $admin, int $orderId, int $courierId): void
    {
        Gate::forUser($admin)->authorize('reviewDelivery', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $courierId): void {
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            $receipt = $dispatch?->receipt;
            if ($receipt === null || ! $receipt->canDecideShortfall($dispatch->reference_portions)) {
                throw new DomainException('Susulan hanya untuk kekurangan yang belum ditutup atau ditugaskan, tanpa konflik penerima. Kiriman jumlah total memerlukan klarifikasi.');
            }
            if (! User::query()->whereKey($courierId)->where('catering_role', 'pengantar')->where('catering_active', true)->exists()) {
                throw ValidationException::withMessages(['courier_id' => 'Pilih akun Pengantar yang aktif.']);
            }

            // Susulan hanya mencakup kekurangan dari acuan yang dibekukan saat keberangkatan.
            $receipt->supplement()->create([
                'courier_id' => $courierId,
                'assigned_by' => $admin->id,
                'portions' => $dispatch->reference_portions - $receipt->received_portions,
                'packages' => $dispatch->shortfallPackages(),
                'assigned_at' => now(),
            ]);
        }, 3);
    }

    public function closeUnsent(User $admin, int $orderId, string $reason): void
    {
        Gate::forUser($admin)->authorize('reviewDelivery', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $reason): void {
            // Kunci keberangkatan yang sama agar penutupan dan penugasan susulan tidak bisa terjadi bersamaan.
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            $receipt = $dispatch?->receipt;
            if ($receipt === null || ! $receipt->canDecideShortfall($dispatch->reference_portions)) {
                throw new DomainException('Sisa hanya bisa ditutup sebelum susulan ditugaskan dan tanpa konflik penerima. Kiriman jumlah total memerlukan klarifikasi.');
            }

            $receipt->shortfallClosure()->create([
                'closed_by' => $admin->id,
                'portions' => $dispatch->reference_portions - $receipt->received_portions,
                'packages' => $dispatch->shortfallPackages(),
                'reason' => $reason,
                'closed_at' => now(),
            ]);
        }, 3);
    }

    public function complete(User $courier, int $supplementId, int|array $receivedPortions, ?string $photoPath = null): void
    {
        Gate::forUser($courier)->authorize('completeDelivery', CateringOrder::class);

        DB::transaction(function () use ($courier, $supplementId, $receivedPortions, $photoPath): void {
            $supplement = CateringDeliverySupplement::query()->where('courier_id', $courier->id)->lockForUpdate()->findOrFail($supplementId);
            if ($supplement->received_at !== null) {
                throw new DomainException('Susulan ini sudah dicatat sampai.');
            }
            if ($supplement->packages !== null) {
                $expected = array_column($supplement->packages, 'portions', 'package_id');
                ksort($expected);
                if (is_array($receivedPortions)) {
                    ksort($receivedPortions);
                }
                if ($expected !== $receivedPortions) {
                    throw new DomainException('Catat selesai hanya jika seluruh jenis dan jumlah paket susulan sesuai. Jika berbeda, hubungi Admin.');
                }
            } elseif ($receivedPortions !== $supplement->portions) {
                throw ValidationException::withMessages(['received_portions' => 'Catat selesai hanya jika seluruh porsi susulan sampai. Jika berbeda, hubungi Admin.']);
            }

            // Catat waktu konfirmasi untuk jumlah susulan ini; jangan timpa kiriman awal.
            $supplement->forceFill(['received_at' => now(), 'photo_path' => $photoPath])->save();
        }, 3);
    }
}
