<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\CateringOrderPackageLine;

final class CateringRecapPackages
{
    public static function forOrder(CateringOrder $order): array
    {
        return $order->packageLines->sortBy('package_id')->values()->map(fn (CateringOrderPackageLine $line): array => [
            'package_id' => $line->package_id,
            'name' => $line->name,
            'contents' => $line->contents,
            'portions' => $line->portions,
        ])->all();
    }

    public static function summarize(iterable $orders): array
    {
        $packages = [];
        $withoutDetails = 0;
        foreach ($orders as $order) {
            $lines = $order['packages'] ?? [];
            if ($lines === []) {
                $withoutDetails += $order['portions'];
            }
            foreach ($lines as $line) {
                // Gabungkan hanya paket dengan identitas dan isi yang sama. Harga tidak menentukan produksi.
                $key = serialize([$line['package_id'], $line['name'], $line['contents']]);
                if (! isset($packages[$key])) {
                    $packages[$key] = $line;
                } else {
                    $packages[$key]['portions'] += $line['portions'];
                }
            }
        }
        $packages = array_values($packages);
        usort($packages, fn (array $a, array $b): int => [$a['name'], $a['contents'], $a['package_id']] <=> [$b['name'], $b['contents'], $b['package_id']]);

        return ['packages' => $packages, 'withoutDetails' => $withoutDetails];
    }
}
