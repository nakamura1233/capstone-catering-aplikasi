<?php

namespace App\Domain\Orders;

use App\Models\CateringDeliveryReview;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;

final class CateringBillingPreview
{
    // Batas input simulasi; bukan tarif resmi katering.
    public const MAX_UNIT_PRICE = 1_000_000;

    /** @return array{portions: int|null, basis: string, lines?: list<array{name: string, portions: int, unit_price: int, subtotal: int}>} */
    public function forOrder(CateringOrder $order): array
    {
        $dispatch = $order->dispatchRecord()->with(['receipt.review', 'receipt.recipientConfirmation', 'receipt.supplement', 'receipt.shortfallClosure'])->first();
        $receipt = $dispatch?->receipt;
        if ($receipt === null) {
            return ['portions' => null, 'basis' => 'Pengantaran belum tercatat sampai.'];
        }
        if ($receipt->hasRecipientDiscrepancy()) {
            return ['portions' => null, 'basis' => 'Konfirmasi penerima berbeda dari catatan Pengantar.'];
        }
        if ($order->packageLines->isNotEmpty()) {
            return $this->forPackages($order, $dispatch);
        }
        if ($receipt->review === null) {
            return ['portions' => null, 'basis' => 'Pemeriksaan awal belum dicatat.'];
        }

        // Ini dasar simulasi hitung, bukan pengesahan penerimaan atau izin menerbitkan tagihan.
        if ($receipt->supplement !== null) {
            if ($receipt->supplement->received_at === null) {
                return ['portions' => null, 'basis' => 'Susulan belum tercatat sampai.'];
            }
            $total = $receipt->received_portions + $receipt->supplement->portions;
            if ($total === $dispatch->reference_portions) {
                return ['portions' => $total, 'basis' => 'Kedua pengantaran tercatat sampai.'];
            }
        } elseif ($receipt->shortfallClosure !== null && $receipt->received_portions + $receipt->shortfallClosure->portions === $dispatch->reference_portions) {
            return ['portions' => $receipt->received_portions, 'basis' => 'Sisa ditutup tanpa susulan.'];
        } elseif ($receipt->review->outcome === CateringDeliveryReview::CHECKED && $dispatch->quantitiesMatch()) {
            return ['portions' => $receipt->received_portions, 'basis' => 'Jumlah cocok pada pemeriksaan Admin.'];
        }

        return ['portions' => null, 'basis' => 'Tindak lanjut pengantaran masih terbuka.'];
    }

    private function forPackages(CateringOrder $order, CateringOrderDispatch $dispatch): array
    {
        ['quantities' => $arrived, 'basis' => $basis] = CateringPackageArrival::forDispatch($order, $dispatch);
        if ($arrived === null) {
            return ['portions' => null, 'basis' => $basis];
        }

        $lines = [];
        foreach ($order->packageLines as $package) {
            $portions = $arrived[$package->package_id];
            $lines[] = [
                'name' => $package->name,
                'portions' => $portions,
                'unit_price' => $package->unit_price,
                'subtotal' => $portions * $package->unit_price,
            ];
        }

        return ['portions' => array_sum($arrived), 'basis' => $basis, 'lines' => $lines];
    }
}
