<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\CateringOrderAddition;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Layanan internal M-01. Pemicu finalisasi, cek plafon, dan antarmuka HTTP
 * belum ditentukan di sini. Aktor harus berasal dari sesi, bukan payload.
 */
final class CateringOrderWorkflow
{
    public function finalize(int $orderId): CateringOrder
    {
        return DB::transaction(function () use ($orderId): CateringOrder {
            $order = $this->lockOrder($orderId);

            if ($order->status !== CateringOrder::SUBMITTED || $order->dispatched_at !== null) {
                throw new DomainException('Hanya pesanan yang masih berstatus pengajuan dapat difinalkan.');
            }

            $order->forceFill([
                'status' => CateringOrder::FINALIZED,
                'final_version' => 1,
                'finalized_at' => now(),
            ])->save();

            return $order;
        }, 3);
    }

    public function requestAddition(User $mandor, int $orderId, int $additionalPortions, string $reason): CateringOrderAddition
    {
        if ($mandor->catering_role !== 'mandor' || ! $mandor->catering_active) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($mandor, $orderId, $additionalPortions, $reason): CateringOrderAddition {
            CateringCreditReview::ensureCanOrder($mandor);
            $order = $this->lockOrder($orderId);

            if ((int) $order->mandor_id !== (int) $mandor->id) {
                throw new AuthorizationException;
            }

            if ($order->packageLines()->exists()) {
                throw new DomainException('Tambahan pesanan paket belum tersedia.');
            }

            if (! CateringOrderSubmissions::isBeforeAdditionCutoff($order->service_date->toDateString(), $order->meal_session)) {
                throw new DomainException(sprintf(
                    'Batas tambahan sesi %s sudah lewat (%s).',
                    ucfirst($order->meal_session),
                    CateringOrderSubmissions::additionCutoffLabel($order->meal_session),
                ));
            }

            $pending = CateringOrderAddition::query()->where('catering_order_id', $order->id)
                ->where('status', CateringOrderAddition::PENDING)->lockForUpdate()->first();
            $state = $this->finalState($order, $pending);

            if ($additionalPortions > CateringOrder::MAX_PORTIONS - $state->portions()) {
                throw new InvalidArgumentException('Jumlah final setelah ditambah melebihi kapasitas penyimpanan.');
            }

            $state->requestAddition($additionalPortions);

            $addition = new CateringOrderAddition;
            $addition->forceFill([
                'catering_order_id' => $order->id,
                'requested_by' => $mandor->id,
                'additional_portions' => $additionalPortions,
                'base_portions' => $state->portions(),
                'base_version' => $state->version(),
                'request_reason' => $this->checkedReason($reason),
                'status' => CateringOrderAddition::PENDING,
            ])->save();

            return $addition;
        }, 3);
    }

    public function decideAddition(User $admin, int $orderId, int $additionId, bool $approve, string $reason): CateringOrderAddition
    {
        if ($admin->catering_role !== 'admin' || ! $admin->catering_active) {
            throw new AuthorizationException;
        }

        $reason = $this->checkedReason($reason);

        return DB::transaction(function () use ($admin, $orderId, $additionId, $approve, $reason): CateringOrderAddition {
            $order = $this->lockOrder($orderId);
            $addition = CateringOrderAddition::query()->where('catering_order_id', $order->id)
                ->lockForUpdate()->findOrFail($additionId);

            if ($addition->status !== CateringOrderAddition::PENDING) {
                throw new DomainException('Tambahan ini sudah diputuskan.');
            }

            $state = $this->finalState($order, $addition);

            if ($approve) {
                if (! CateringOrderSubmissions::isBeforeAdditionCutoff($order->service_date->toDateString(), $order->meal_session)) {
                    throw new DomainException(sprintf(
                        'Batas tambahan sesi %s sudah lewat (%s). Tambahan hanya dapat ditolak.',
                        ucfirst($order->meal_session),
                        CateringOrderSubmissions::additionCutoffLabel($order->meal_session),
                    ));
                }

                if ($addition->base_version !== $state->version() || $addition->base_portions !== $state->portions()) {
                    throw new DomainException('Acuan pengajuan sudah berubah; tinjau ulang tambahan ini.');
                }

                // Cek keberangkatan dan simpan jumlah serta keputusan dalam transaksi yang sama.
                $state->approveAddition();
                $order->forceFill(['portions' => $state->portions(), 'final_version' => $state->version()])->save();
            } else {
                $state->rejectAddition();
            }

            $addition->forceFill([
                'status' => $approve ? CateringOrderAddition::APPROVED : CateringOrderAddition::REJECTED,
                'decided_by' => $admin->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
                'result_portions' => $state->portions(),
                'result_version' => $state->version(),
            ])->save();

            return $addition;
        }, 3);
    }

    /**
     * Kunci pesanan lebih dulu untuk menyelaraskan pengajuan dan keputusan.
     * Pencatatan keberangkatan M-02 memakai baris acuan yang sama.
     */
    private function lockOrder(int $orderId): CateringOrder
    {
        return CateringOrder::query()->lockForUpdate()->findOrFail($orderId);
    }

    private function finalState(CateringOrder $order, ?CateringOrderAddition $pending): FinalOrder
    {
        if ($order->status !== CateringOrder::FINALIZED || $order->final_version === null) {
            throw new DomainException('Tambahan hanya berlaku untuk pesanan yang sudah final.');
        }

        return FinalOrder::restore($order->portions, $order->final_version, $pending?->additional_portions, $order->dispatched_at !== null);
    }

    private function checkedReason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '' || Str::length($reason) > 500) {
            throw new InvalidArgumentException('Alasan wajib diisi, maksimal 500 karakter.');
        }

        return $reason;
    }
}
