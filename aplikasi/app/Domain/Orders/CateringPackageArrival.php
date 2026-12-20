<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;

final class CateringPackageArrival
{
    /** @return array{quantities: array<int, int>|null, basis: string} */
    public static function forDispatch(CateringOrder $order, ?CateringOrderDispatch $dispatch): array
    {
        $receipt = $dispatch?->receipt;
        if ($receipt === null) {
            return ['quantities' => null, 'basis' => 'Pengantaran belum tercatat sampai.'];
        }
        $arrived = $receipt->received_packages;
        $ordered = $order->packageLines->pluck('portions', 'package_id')->all();
        $invalid = ['quantities' => null, 'basis' => 'Catatan jumlah per paket belum konsisten.'];
        if ($arrived === null || $ordered === [] || array_diff_key($ordered, $arrived) !== [] || array_diff_key($arrived, $ordered) !== []) {
            return $invalid;
        }

        $shortfall = [];
        foreach ($ordered as $id => $portions) {
            if (! is_int($arrived[$id]) || $arrived[$id] < 0 || $arrived[$id] > $portions) {
                return $invalid;
            }
            if ($arrived[$id] < $portions) {
                $shortfall[$id] = $portions - $arrived[$id];
            }
        }

        $supplement = $receipt->supplement;
        $closure = $receipt->shortfallClosure;
        if ($supplement !== null || $closure !== null) {
            $decision = $supplement ?? $closure;
            if (($supplement !== null && $closure !== null) || $decision->packages === null
                || array_column($decision->packages, 'portions', 'package_id') != $shortfall) {
                return $invalid;
            }
            if ($supplement !== null) {
                if ($supplement->received_at === null) {
                    return ['quantities' => null, 'basis' => 'Susulan belum tercatat sampai.'];
                }

                // Susulan menambah jumlah per jenis hanya setelah seluruh susulan sampai.
                return ['quantities' => $ordered, 'basis' => 'Jumlah sampai mencakup kiriman awal dan susulan.'];
            }

            return ['quantities' => $arrived, 'basis' => 'Sisa tidak disusulkan. Hanya paket yang sampai yang dihitung.'];
        }
        if ($shortfall !== []) {
            return ['quantities' => null, 'basis' => 'Kekurangan paket belum diputuskan.'];
        }

        return ['quantities' => $arrived, 'basis' => 'Pesanan paket tercatat sampai seluruhnya.'];
    }

    public static function lines(CateringOrder $order, array $quantities): array
    {
        return $order->packageLines->map(fn ($package): array => [
            'package_id' => $package->package_id,
            'name' => $package->name,
            'contents' => $package->contents,
            'portions' => $quantities[$package->package_id],
        ])->all();
    }
}
