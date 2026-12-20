<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CateringRecapPublications
{
    /** @param iterable<int, CateringOrder> $orders @return list<array<string, mixed>> */
    public static function snapshotForOrders(iterable $orders): array
    {
        $rows = [];
        foreach ($orders as $order) {
            $rows[] = [
                'order_id' => $order->id,
                'mandor_id' => $order->mandor_id,
                'mandor_name' => $order->mandor->name,
                'portions' => $order->portions,
                'order_version' => $order->final_version,
            ] + ($order->packageLines->isEmpty() ? [] : ['packages' => CateringRecapPackages::forOrder($order)]);
        }

        return $rows;
    }

    public function publish(User $admin, string $serviceDate, string $mealSession): CateringRecapPublication
    {
        Gate::forUser($admin)->authorize('publishRecap', CateringOrder::class);
        $key = ['service_date' => $serviceDate, 'meal_session' => $mealSession];

        return DB::transaction(function () use ($admin, $key): CateringRecapPublication {
            // Kunci sesi menjaga penomoran terbitan. Kunci pesanan menjaga isi
            // salinan tetap konsisten dengan keputusan tambahan yang bersamaan.
            $session = DB::table('catering_meal_sessions')->where($key)->lockForUpdate()->first();
            if ($session === null || $session->closed_at === null) {
                throw new DomainException('Tutup sesi sebelum menerbitkan rekap.');
            }

            $orders = CateringOrder::query()->where($key)->where('status', CateringOrder::FINALIZED)
                ->orderBy('id')->with(['mandor:id,name', 'packageLines'])->lockForUpdate()->get();

            if ($orders->isEmpty()) {
                throw new DomainException('Tidak ada pesanan final untuk diterbitkan.');
            }

            $snapshot = self::snapshotForOrders($orders);

            $latest = CateringRecapPublication::query()->where($key)->latest('version')->first();
            // MySQL dapat mengubah urutan kunci objek JSON tanpa mengubah isinya.
            if ($latest !== null && $latest->snapshot == $snapshot) {
                throw new DomainException('Isi rekap belum berubah dari terbitan terakhir.');
            }

            return CateringRecapPublication::query()->create($key + [
                'version' => ($latest?->version ?? 0) + 1,
                'total_portions' => $orders->sum('portions'),
                'snapshot' => $snapshot,
                'published_by' => $admin->id,
                'published_at' => now(),
            ]);
        }, 3);
    }
}
