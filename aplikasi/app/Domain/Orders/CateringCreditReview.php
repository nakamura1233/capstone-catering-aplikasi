<?php

namespace App\Domain\Orders;

use App\Models\CateringDemoInvoice;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CateringCreditReview
{
    public const HOLD_NOTICE = 'Pemesanan sementara ditahan. Hubungi Admin.';

    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public static function isHeld(User $mandor): bool
    {
        return self::enabled() && $mandor->catering_order_held;
    }

    public static function ensureCanOrder(User $mandor): void
    {
        // Pengajuan dan keputusan Admin memakai kunci akun yang sama, tanpa mengubah status login.
        if (self::enabled() && self::isHeld(User::query()->lockForUpdate()->findOrFail($mandor->id))) {
            throw new DomainException(self::HOLD_NOTICE);
        }
    }

    public function reviewMonths(): int
    {
        return (int) (DB::table('catering_credit_policies')->where('id', 1)->value('review_months') ?? 1);
    }

    public function setReviewMonths(int $months, User $admin): void
    {
        DB::table('catering_credit_policies')->upsert([
            ['id' => 1, 'review_months' => $months, 'updated_by' => $admin->id, 'updated_at' => now()],
        ], ['id'], ['review_months', 'updated_by', 'updated_at']);
    }

    public function eligible(array $mandorIds, int $months): Collection
    {
        $today = today();

        return CateringDemoInvoice::query()->join('catering_orders', 'catering_orders.id', '=', 'catering_demo_invoices.order_id')
            ->select('catering_demo_invoices.*', 'catering_orders.mandor_id')->withSum('payments', 'amount')
            ->whereIn('catering_orders.mandor_id', $mandorIds)
            ->whereDate('due_on', '<=', $today)
            ->whereRaw('total > COALESCE((SELECT SUM(amount) FROM catering_demo_payments WHERE invoice_id = catering_demo_invoices.id), 0)')
            ->orderBy('due_on')->get()
            // Umur dihitung dari jatuh tempo, bukan dari transaksi pembayaran terakhir.
            ->filter(fn (CateringDemoInvoice $invoice): bool => $invoice->due_on->addMonthsNoOverflow($months)->lte($today))
            ->groupBy('mandor_id');
    }

    public function changePermission(User $mandor, User $admin, bool $hold, string $reason): void
    {
        DB::transaction(function () use ($mandor, $admin, $hold, $reason): void {
            $locked = User::query()->where('catering_role', 'mandor')->lockForUpdate()->findOrFail($mandor->id);
            if ($locked->catering_order_held === $hold) {
                throw ValidationException::withMessages(['credit' => 'Izin pesan Mandor sudah berada pada status tersebut.']);
            }
            if ($hold && ! $this->eligible([$locked->id], $this->reviewMonths())->has($locked->id)) {
                throw ValidationException::withMessages(['credit' => 'Belum ada tagihan bersisa yang mencapai umur tunggakan untuk ditahan.']);
            }
            $locked->forceFill(['catering_order_held' => $hold])->save();
            DB::table('catering_order_permission_events')->insert([
                'mandor_id' => $locked->id,
                'recorded_by' => $admin->id,
                'action' => $hold ? 'hold' : 'release',
                'reason' => $reason,
                'recorded_at' => now(),
            ]);
        }, 3);
    }
}
