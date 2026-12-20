<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CateringOrderDispatches
{
    public function dispatch(User $admin, int $orderId, int|array $carriedPortions, int $referenceVersion): void
    {
        Gate::forUser($admin)->authorize('dispatchOrder', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $carriedPortions, $referenceVersion): void {
            // Sama dengan keputusan tambahan: kunci pesanan lebih dulu supaya
            // versi yang dibekukan dan batas perubahan porsi tidak bisa terpisah.
            $order = CateringOrder::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->dispatched_at !== null) {
                throw new DomainException('Kiriman sudah berangkat.');
            }
            if ($order->status !== CateringOrder::FINALIZED || $order->final_version === null) {
                throw new DomainException('Hanya pesanan final yang dapat diberangkatkan.');
            }
            if ($order->final_version !== $referenceVersion) {
                throw new DomainException('Versi pesanan sudah berubah. Periksa kembali acuan dan porsi yang dibawa.');
            }

            $publication = $this->currentPublicationFor($order);
            if ($publication === null) {
                throw new DomainException('Terbitkan rekap yang memuat versi final ini sebelum mencatat keberangkatan.');
            }

            if (! $order->hasDeliveryDestination()) {
                throw new DomainException('Minta Mandor melengkapi tujuan pengantaran sebelum mencatat keberangkatan.');
            }

            $referencePackages = CateringRecapPackages::forOrder($order);
            $packageSnapshot = $this->freezePackages($referencePackages, $carriedPortions);

            $order->dispatchRecord()->create([
                'publication_id' => $publication->id,
                'dispatched_by' => $admin->id,
                'reference_portions' => $order->portions,
                'reference_version' => $order->final_version,
                'carried_portions' => $packageSnapshot === null ? $carriedPortions : array_sum(array_column($packageSnapshot, 'carried_portions')),
                'package_snapshot' => $packageSnapshot,
            ]);
            $order->forceFill(['dispatched_at' => now()])->save();
        }, 3);
    }

    public function currentPublicationFor(CateringOrder $order): ?CateringRecapPublication
    {
        $latest = CateringRecapPublication::query()
            ->where('service_date', $order->service_date->toDateString())
            ->where('meal_session', $order->meal_session)->latest('version')->first();

        foreach ($latest?->snapshot ?? [] as $row) {
            if ($row['order_id'] === $order->id && $row['order_version'] === $order->final_version && $row['portions'] === $order->portions
                && ($row['packages'] ?? []) == CateringRecapPackages::forOrder($order)) {
                return $latest;
            }
        }

        return null;
    }

    private function freezePackages(array $reference, int|array $carried): ?array
    {
        if ($reference === [] && is_int($carried)) {
            return null;
        }
        $expected = array_column($reference, 'portions', 'package_id');
        if ($expected === [] || ! is_array($carried) || array_diff_key($expected, $carried) !== [] || array_diff_key($carried, $expected) !== []) {
            throw new DomainException('Isi jumlah dibawa untuk setiap paket pada rekap ini.');
        }

        // Nol sah untuk satu jenis yang tidak dibawa, tapi kiriman tidak boleh kosong.
        foreach ($expected as $id => $limit) {
            if (! is_int($carried[$id]) || $carried[$id] < 0 || $carried[$id] > $limit) {
                throw new DomainException('Jumlah dibawa per paket harus antara nol dan jumlah acuan.');
            }
        }
        if (array_sum($carried) === 0) {
            throw new DomainException('Catat keberangkatan hanya jika ada paket yang dibawa.');
        }

        return array_map(fn (array $line): array => $line + ['carried_portions' => $carried[$line['package_id']]], $reference);
    }
}
