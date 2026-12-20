<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringDemoLedger;
use App\Models\CateringDemoCashCollection;
use App\Models\CateringDemoInvoice;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CateringDemoInvoiceController extends Controller
{
    public function __construct(private CateringDemoLedger $ledger) {}

    public function index(Request $request): Response
    {
        $this->ensureDemo();
        $user = $request->user();
        $admin = Gate::allows('reviewDelivery', CateringOrder::class);
        $isMandor = $user->catering_active && $user->catering_role === 'mandor';
        abort_unless($admin || $isMandor, 403);

        $status = $request->query('status', 'semua');
        if (! in_array($status, ['semua', 'belum-lunas', 'jatuh-tempo', 'menunggu-setoran', 'lunas'], true)) {
            $status = 'semua';
        }
        $mandorFilter = $admin ? filter_var($request->query('mandor'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $mandorId = $mandorFilter === false ? null : (int) $mandorFilter;

        $base = CateringDemoInvoice::query()
            ->with(['order.mandor:id,name,catering_order_held', 'order.demoCash.courier:id,name'])
            ->withSum('payments', 'amount');

        if (! $admin) {
            $base->whereHas('order', fn ($q) => $q->where('mandor_id', $user->id));
        }

        $today = now('Asia/Jakarta')->startOfDay();
        $all = (clone $base)->orderByDesc('id')->get();

        $allUninvoicedCash = CateringDemoCashCollection::query()
            ->whereNull('payment_id')
            ->whereHas('order', function ($q) use ($admin, $user): void {
                $q->whereDoesntHave('demoInvoice');
                if (! $admin) {
                    $q->where('mandor_id', $user->id);
                }
            })
            ->with(['order.mandor:id,name,catering_order_held', 'courier:id,name'])
            ->orderByDesc('id')
            ->get();

        $summary = [
            'totalOutstanding' => 0,
            'unpaidCount' => 0,
            'overdueCount' => 0,
            'pendingCashCount' => 0,
            'pendingCashAmount' => 0,
            'paidCount' => 0,
            'totalCount' => $all->count(),
        ];
        $mandorDebts = [];

        foreach ($all as $inv) {
            $paid = (int) ($inv->payments_sum_amount ?? 0);
            $bal = max(0, $inv->total - $paid);
            $isOverdue = $bal > 0 && $inv->due_on !== null && $inv->due_on->lt($today);
            $cash = $inv->order?->demoCash;
            $hasPendingCash = $cash !== null && $cash->payment_id === null;

            if ($bal > 0) {
                $summary['totalOutstanding'] += $bal;
                $summary['unpaidCount']++;
                if ($isOverdue) {
                    $summary['overdueCount']++;
                }
                if ($admin && $inv->order?->mandor) {
                    $mid = $inv->order->mandor->id;
                    $mandorDebts[$mid] ??= [
                        'id' => $mid,
                        'name' => $inv->order->mandor->name,
                        'held' => (bool) $inv->order->mandor->catering_order_held,
                        'unpaid_count' => 0,
                        'overdue_count' => 0,
                        'outstanding' => 0,
                        'pending_cash' => 0,
                    ];
                    $mandorDebts[$mid]['unpaid_count']++;
                    $mandorDebts[$mid]['outstanding'] += $bal;
                    if ($isOverdue) {
                        $mandorDebts[$mid]['overdue_count']++;
                    }
                    if ($hasPendingCash) {
                        $mandorDebts[$mid]['pending_cash'] += $cash->amount;
                    }
                }
            } else {
                $summary['paidCount']++;
            }

            if ($hasPendingCash) {
                $summary['pendingCashCount']++;
                $summary['pendingCashAmount'] += $cash->amount;
            }
        }

        foreach ($allUninvoicedCash as $cash) {
            $summary['pendingCashCount']++;
            $summary['pendingCashAmount'] += $cash->amount;
            if ($admin && $cash->order?->mandor) {
                $mid = $cash->order->mandor->id;
                $mandorDebts[$mid] ??= [
                    'id' => $mid,
                    'name' => $cash->order->mandor->name,
                    'held' => (bool) $cash->order->mandor->catering_order_held,
                    'unpaid_count' => 0,
                    'overdue_count' => 0,
                    'outstanding' => 0,
                    'pending_cash' => 0,
                ];
                $mandorDebts[$mid]['pending_cash'] += $cash->amount;
            }
        }

        uasort($mandorDebts, fn (array $a, array $b): int => [$b['outstanding'], $b['pending_cash']] <=> [$a['outstanding'], $a['pending_cash']]);

        $filteredUninvoicedCash = in_array($status, ['semua', 'menunggu-setoran'], true)
            ? $allUninvoicedCash->filter(fn (CateringDemoCashCollection $cash): bool => $mandorId === null || (int) ($cash->order?->mandor_id ?? 0) === $mandorId)->values()
            : collect();

        $filtered = $all->filter(function (CateringDemoInvoice $inv) use ($status, $mandorId, $today): bool {
            if ($mandorId !== null && (int) ($inv->order?->mandor_id ?? 0) !== $mandorId) {
                return false;
            }
            $paid = (int) ($inv->payments_sum_amount ?? 0);
            $bal = max(0, $inv->total - $paid);
            $isOverdue = $bal > 0 && $inv->due_on !== null && $inv->due_on->lt($today);
            $cash = $inv->order?->demoCash;
            $hasPendingCash = $cash !== null && $cash->payment_id === null;

            return match ($status) {
                'belum-lunas' => $bal > 0,
                'jatuh-tempo' => $isOverdue,
                'menunggu-setoran' => $hasPendingCash,
                'lunas' => $bal === 0,
                default => true,
            };
        })->sortBy(function (CateringDemoInvoice $inv): array {
            $paid = (int) ($inv->payments_sum_amount ?? 0);
            $bal = max(0, $inv->total - $paid);
            $dueSort = $inv->due_on?->toDateString() ?? '9999-12-31';

            return [$bal === 0 ? 1 : 0, $bal > 0 ? $dueSort : '0000-00-00', -$inv->id];
        })->values();

        $selectedMandor = $mandorId !== null ? User::query()->where('catering_role', 'mandor')->find($mandorId, ['id', 'name']) : null;

        return response()->view('catering.demo-invoices', [
            'admin' => $admin,
            'status' => $status,
            'mandorId' => $mandorId,
            'selectedMandor' => $selectedMandor,
            'today' => $today,
            'summary' => $summary,
            'mandorDebts' => array_values($mandorDebts),
            'invoices' => $filtered,
            'uninvoicedCash' => $filteredUninvoicedCash,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, CateringOrder $order): Response
    {
        $this->ensureDemo();
        $admin = Gate::allows('reviewDelivery', CateringOrder::class);
        abort_unless($admin || Gate::allows('requestAddition', $order), 404);
        $invoice = CateringDemoInvoice::query()->with('payments')->where('order_id', $order->id)->first();
        abort_if(! $admin && $invoice === null, 404);
        $limit = $admin ? filter_var($request->query('plafon'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999_999_999_999]]) : false;

        return response()->view('catering.demo-invoice', [
            'order' => $order,
            'admin' => $admin,
            'invoice' => $invoice,
            'defaultDueOn' => $this->ledger->defaultDueOn($order),
            'cash' => $admin ? $order->demoCash()->with('courier:id,name')->first() : $order->demoCash()->first(),
            'quote' => $invoice === null ? $this->ledger->quote($order) : null,
            'balance' => $invoice === null ? null : max(0, $invoice->total - (int) $invoice->payments->sum('amount')),
            'outstanding' => $admin && $invoice !== null ? $this->ledger->outstandingFor($order->mandor_id) : null,
            'limit' => $limit === false ? null : $limit,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CateringOrder $order): RedirectResponse
    {
        $this->ensureDemo();
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate(['due_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$order->service_date->toDateString()]]);
        $this->ledger->issue($order, $request->user(), $data['due_on'] ?? null);

        return to_route('catering.panel.orders.demo-invoice', $order)->with('demo_notice', 'Tagihan demo terbit.');
    }

    public function payment(Request $request, CateringOrder $order): RedirectResponse
    {
        $this->ensureDemo();
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate([
            'method' => ['required', 'in:transfer,tunai'],
            'reference' => ['required', 'string', 'max:80', 'not_regex:/\A@cash:/i'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $this->ledger->recordPayment($order, $request->user(), $data);

        return to_route('catering.panel.orders.demo-invoice', $order)->with('demo_notice', 'Pembayaran demo dicatat; tidak ada uang yang dipindahkan.');
    }

    public function collectCash(Request $request, CateringOrderDispatch $dispatch): RedirectResponse
    {
        $this->ensureDemo();
        Gate::authorize('completeDelivery', CateringOrder::class);
        abort_unless($dispatch->courier_id === $request->user()->id, 404);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:999999999999']]);
        $this->ledger->collectCash($dispatch, $request->user(), (int) $data['amount']);

        return to_route('catering.panel')->with('delivery_notice', 'Tunai demo tercatat dan menunggu setoran. Saldo tagihan belum berubah.');
    }

    public function confirmDeposit(Request $request, CateringOrder $order): RedirectResponse
    {
        $this->ensureDemo();
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $this->ledger->confirmDeposit($order, $request->user());

        return to_route('catering.panel.orders.demo-invoice', $order)->with('demo_notice', 'Setoran dikonfirmasi dan sisa tagihan demo diperbarui.');
    }

    private function ensureDemo(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
    }
}
