<?php

namespace App\Domain\Orders;

use App\Models\CateringDeliveryReview;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CateringDeliveries
{
    public function assign(User $admin, int $orderId, int $courierId): void
    {
        Gate::forUser($admin)->authorize('dispatchOrder', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $courierId): void {
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            if ($dispatch === null) {
                throw new DomainException('Catat keberangkatan sebelum menugaskan Pengantar.');
            }
            if ($dispatch->courier_id !== null) {
                throw new DomainException('Tujuan ini sudah ditugaskan. Penugasan tidak dapat ditimpa.');
            }
            if (! User::query()->whereKey($courierId)->where('catering_role', 'pengantar')->where('catering_active', true)->exists()) {
                throw ValidationException::withMessages(['courier_id' => 'Pilih akun Pengantar yang aktif.']);
            }

            $dispatch->forceFill(['courier_id' => $courierId, 'assigned_by' => $admin->id, 'assigned_at' => now()])->save();
        }, 3);
    }

    public function recordRecipientConfirmation(User $admin, int $orderId, string $recipient, int $portions, string $source): void
    {
        Gate::forUser($admin)->authorize('reviewDelivery', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $recipient, $portions, $source): void {
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            $receipt = $dispatch?->receipt;
            if ($receipt === null) {
                throw new DomainException('Catat jumlah sampai oleh Pengantar sebelum menambah konfirmasi penerima.');
            }
            if ($receipt->received_packages !== null) {
                throw new DomainException('Konfirmasi penerima per paket belum tersedia.');
            }
            if ($receipt->recipientConfirmation()->exists()) {
                throw new DomainException('Konfirmasi pertama sudah tercatat dan tidak dapat ditimpa.');
            }

            // Pernyataan penerima adalah sumber terpisah. Jangan mengganti
            // jumlah Pengantar, hasil pemeriksaan awal, atau status tagihan.
            $receipt->recipientConfirmation()->create([
                'recorded_by' => $admin->id,
                'recipient_label' => $recipient,
                'confirmed_portions' => $portions,
                'source_note' => $source,
                'recorded_at' => now(),
            ]);
        }, 3);
    }

    public function review(User $admin, int $orderId, string $outcome, string $notes): void
    {
        Gate::forUser($admin)->authorize('reviewDelivery', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $outcome, $notes): void {
            // Gunakan kunci yang sama dengan pencatatan penerimaan agar Admin
            // hanya meninjau catatan yang sudah tersimpan untuk tujuan ini.
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            $receipt = $dispatch?->receipt;
            if ($receipt === null) {
                throw new DomainException('Belum ada catatan Pengantar untuk diperiksa.');
            }
            if ($receipt->review()->exists()) {
                throw new DomainException('Pemeriksaan awal untuk tujuan ini sudah dicatat.');
            }
            if ($outcome === CateringDeliveryReview::CHECKED && (! $dispatch->quantitiesMatch() || $receipt->hasRecipientDiscrepancy())) {
                throw new DomainException('Jumlah tidak cocok. Catat sebagai perlu tindak lanjut.');
            }

            // Tidak mengubah jumlah asli dan tidak menetapkan kelayakan tagihan.
            $receipt->review()->create([
                'reviewed_by' => $admin->id,
                'outcome' => $outcome,
                'notes' => $notes,
                'reviewed_at' => now(),
            ]);
        }, 3);
    }

    public function recordClarification(User $admin, int $orderId, string $notes): void
    {
        Gate::forUser($admin)->authorize('reviewDelivery', CateringOrder::class);

        DB::transaction(function () use ($admin, $orderId, $notes): void {
            $dispatch = CateringOrderDispatch::query()->where('catering_order_id', $orderId)->lockForUpdate()->first();
            $receipt = $dispatch?->receipt;
            if ($receipt === null || ! $receipt->needsFollowUp()) {
                throw new DomainException('Hasil klarifikasi hanya untuk kiriman yang perlu tindak lanjut.');
            }
            if ($receipt->clarification()->exists()) {
                throw new DomainException('Hasil klarifikasi sudah tercatat dan tidak dapat ditimpa.');
            }

            // Catat temuan terpisah. Jangan ubah angka asal, pemeriksaan awal, atau kelayakan tagihan.
            $receipt->clarification()->create([
                'recorded_by' => $admin->id,
                'notes' => $notes,
                'recorded_at' => now(),
            ]);
        }, 3);
    }

    public function complete(User $courier, int $dispatchId, int|array $received, ?string $note = null, ?string $photoPath = null): void
    {
        Gate::forUser($courier)->authorize('completeDelivery', CateringOrder::class);

        DB::transaction(function () use ($courier, $dispatchId, $received, $note, $photoPath): void {
            $dispatch = CateringOrderDispatch::query()->where('courier_id', $courier->id)->lockForUpdate()->findOrFail($dispatchId);
            if ($dispatch->receipt()->exists()) {
                throw new DomainException('Penerimaan tujuan ini sudah dicatat.');
            }
            $packages = $dispatch->package_snapshot;
            if ($packages === null && is_int($received)) {
                if ($received < 1 || $received > $dispatch->carried_portions) {
                    throw ValidationException::withMessages(['received_portions' => 'Isi setidaknya 1 porsi dan tidak lebih dari jumlah yang dibawa.']);
                }
                $receivedPortions = $received;
                $hasDiscrepancy = $received !== $dispatch->reference_portions || $received !== $dispatch->carried_portions;
            } elseif ($packages !== null && is_array($received)) {
                $hasDiscrepancy = $this->checkReceivedPackages($packages, $received);
                $receivedPortions = array_sum($received);
            } else {
                throw new DomainException('Gunakan rincian penerimaan yang sesuai dengan kiriman ini.');
            }

            // Selisih bisa muncul sebelum berangkat atau saat serah terima.
            // Pengantar mencatat yang diketahui, bukan menetapkan penyebab.
            $note = trim($note ?? '');
            if ($hasDiscrepancy && $note === '') {
                throw ValidationException::withMessages(['discrepancy_note' => 'Karena jumlah berbeda, tulis singkat apa yang terjadi di tujuan.']);
            }

            // Ini pengakuan Pengantar untuk satu tujuan, bukan persetujuan penerima
            // atau keputusan Admin bahwa porsi ini boleh ditagih.
            $dispatch->receipt()->create([
                'recorded_by' => $courier->id,
                'received_portions' => $receivedPortions,
                'received_packages' => is_array($received) ? $received : null,
                'photo_path' => $photoPath,
                'discrepancy_note' => $hasDiscrepancy ? $note : null,
                'recorded_at' => now(),
            ]);
        }, 3);
    }

    private function checkReceivedPackages(array $packages, array $received): bool
    {
        $expected = array_column($packages, 'carried_portions', 'package_id');
        if (array_diff_key($expected, $received) !== [] || array_diff_key($received, $expected) !== []) {
            throw new DomainException('Isi jumlah sampai untuk setiap paket pada kiriman ini.');
        }
        $hasDiscrepancy = false;
        foreach ($packages as $package) {
            $quantity = $received[$package['package_id']];
            if (! is_int($quantity) || $quantity < 0 || $quantity > $package['carried_portions']) {
                throw new DomainException('Jumlah sampai per paket harus antara nol dan jumlah dibawa.');
            }
            $hasDiscrepancy = $hasDiscrepancy || $quantity !== $package['carried_portions'] || $quantity !== $package['portions'];
        }
        if (array_sum($received) === 0) {
            throw new DomainException('Belum ada paket yang sampai. Kiriman tidak ditandai selesai.');
        }

        return $hasDiscrepancy;
    }
}
