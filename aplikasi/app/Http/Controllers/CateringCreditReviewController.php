<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringCreditReview;
use App\Models\CateringDemoInvoice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CateringCreditReviewController extends Controller
{
    public function index(CateringCreditReview $review): Response
    {
        $this->authorizeReview();
        $mandors = User::query()->where('catering_role', 'mandor')->where('catering_active', true)
            ->orderByDesc('catering_order_held')->orderBy('name')->orderBy('id')->paginate(20);
        $ids = $mandors->modelKeys();
        $months = $review->reviewMonths();
        $lastEvents = $ids === []
            ? collect()
            : DB::table('catering_order_permission_events as event')->join('users as actor', 'actor.id', '=', 'event.recorded_by')
                ->whereIn('event.id', DB::table('catering_order_permission_events')->selectRaw('MAX(id)')->whereIn('mandor_id', $ids)->groupBy('mandor_id'))
                ->get(['event.mandor_id', 'event.reason', 'event.recorded_at', 'actor.name'])->keyBy('mandor_id');

        $runningDebt = [];
        if ($ids !== []) {
            $unpaid = CateringDemoInvoice::query()
                ->join('catering_orders', 'catering_orders.id', '=', 'catering_demo_invoices.order_id')
                ->select('catering_demo_invoices.*', 'catering_orders.mandor_id')
                ->withSum('payments', 'amount')
                ->whereIn('catering_orders.mandor_id', $ids)
                ->whereRaw('total > COALESCE((SELECT SUM(amount) FROM catering_demo_payments WHERE invoice_id = catering_demo_invoices.id), 0)')
                ->get();
            foreach ($unpaid as $inv) {
                $mid = (int) $inv->mandor_id;
                $bal = max(0, $inv->total - (int) ($inv->payments_sum_amount ?? 0));
                $runningDebt[$mid] ??= ['count' => 0, 'amount' => 0];
                $runningDebt[$mid]['count']++;
                $runningDebt[$mid]['amount'] += $bal;
            }
        }

        return response()->view('catering.credit-review', [
            'mandors' => $mandors,
            'months' => $months,
            'eligible' => $review->eligible($ids, $months),
            'runningDebt' => $runningDebt,
            'lastEvents' => $lastEvents,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function policy(Request $request, CateringCreditReview $review): RedirectResponse
    {
        $this->authorizeReview();
        $data = $request->validate(['months' => ['required', 'integer', 'min:1', 'max:12']]);
        $review->setReviewMonths((int) $data['months'], $request->user());

        return to_route('catering.panel.credit-review')->with('credit_notice', 'Batas waktu tinjauan diperbarui. Izin pemesanan tidak berubah otomatis.');
    }

    public function change(Request $request, User $mandor, CateringCreditReview $review): RedirectResponse
    {
        $this->authorizeReview();
        abort_unless($mandor->catering_role === 'mandor' && $mandor->catering_active, 404);
        $data = $request->validate([
            'action' => ['required', 'in:hold,release'],
            'reason' => ['required', 'string', 'max:300'],
        ]);
        $hold = $data['action'] === 'hold';
        $review->changePermission($mandor, $request->user(), $hold, $data['reason']);

        return to_route('catering.panel.credit-review')->with('credit_notice', $hold ? 'Izin pesan ditahan; akun Mandor tetap aktif.' : 'Izin pesan dibuka kembali.');
    }

    private function authorizeReview(): void
    {
        abort_unless(CateringCreditReview::enabled(), 404);
        Gate::authorize('manage-catering-accounts');
    }
}
