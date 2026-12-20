<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Http\Requests\StoreCateringOrderRequest;
use App\Models\CateringDailyPackage;
use App\Models\CateringDeliverySupplement;
use App\Models\CateringDemoInvoice;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;
use App\Models\CateringRecapPublication;
use App\Models\User;
use App\Support\CateringOrderDestination;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CateringOrderPanelController extends Controller
{
    public function index(Request $request, CateringOrderSubmissions $submissions, CateringMealSessions $sessions): Response
    {
        $account = $request->user();
        if ($account->catering_active && isset(User::CATERING_STAFF_ROLES[$account->catering_role])) {
            $isCourier = $account->can('completeDelivery', CateringOrder::class);
            $deliveries = $isCourier
                ? CateringOrderDispatch::query()->where('courier_id', $account->id)->with(['order.mandor:id,name', 'receipt.review', 'receipt.shortfallClosure:id,receipt_id', 'receipt.supplement:id,receipt_id,received_at'])->latest('id')->simplePaginate(15)
                : null;

            $courierSummary = null;
            if ($isCourier) {
                $assignedBase = CateringOrderDispatch::query()->where('courier_id', $account->id);
                $courierSummary = [
                    'pending' => (clone $assignedBase)->whereDoesntHave('receipt')->count(),
                    'completed' => (clone $assignedBase)->whereHas('receipt')->count(),
                    'supplements' => CateringDeliverySupplement::query()->where('courier_id', $account->id)->whereNull('received_at')->count(),
                ];
            }

            if ($deliveries !== null && app()->environment(['local', 'testing'])) {
                $deliveries->getCollection()->load('order.demoCash');
            }

            $kitchenSlots = null;
            if ($account->can('viewKitchenRecap', CateringOrder::class)) {
                $clock = now('Asia/Jakarta');
                $kitchenSlots = [];
                foreach (['Hari ini' => $clock->toDateString(), 'Besok' => $clock->copy()->addDay()->toDateString()] as $dayLabel => $d) {
                    foreach (CateringOrder::MEAL_SESSIONS as $ms) {
                        $slotFilter = ['service_date' => $d, 'meal_session' => $ms];
                        $isClosed = $sessions->isClosed($d, $ms);
                        $pub = $isClosed
                            ? CateringRecapPublication::query()->where($slotFilter)->with('kitchenProgress')->latest('version')->first()
                            : null;
                        $openPortions = $isClosed
                            ? 0
                            : (int) CateringOrder::query()->where($slotFilter)->where('status', CateringOrder::SUBMITTED)->sum('portions');

                        if ($pub !== null) {
                            $prog = $pub->kitchenProgress?->status;
                            $statusLabel = match ($prog) {
                                'ready' => 'Siap diantar',
                                'cooking' => 'Sedang dimasak',
                                default => 'Perlu mulai masak',
                            };
                            $kitchenSlots[] = [
                                'service_date' => $d,
                                'meal_session' => $ms,
                                'label' => $dayLabel.' · '.ucfirst($ms),
                                'portions' => $pub->total_portions.' porsi final',
                                'status' => $statusLabel,
                                'state' => $prog ?? 'waiting',
                            ];
                        } elseif ($isClosed) {
                            $kitchenSlots[] = [
                                'service_date' => $d,
                                'meal_session' => $ms,
                                'label' => $dayLabel.' · '.ucfirst($ms),
                                'portions' => 'Menunggu terbitan Admin',
                                'status' => 'Sesi ditutup',
                                'state' => 'closed',
                            ];
                        } else {
                            $kitchenSlots[] = [
                                'service_date' => $d,
                                'meal_session' => $ms,
                                'label' => $dayLabel.' · '.ucfirst($ms),
                                'portions' => $openPortions > 0 ? $openPortions.' porsi sementara' : 'Belum ada pesanan',
                                'status' => $openPortions > 0 ? 'Perkiraan bahan' : 'Kosong',
                                'state' => $openPortions > 0 ? 'open' : 'empty',
                            ];
                        }
                    }
                }
            }

            return response()->view('catering.staff-panel', [
                'account' => $account,
                'staffRole' => User::CATERING_STAFF_ROLES[$account->catering_role],
                'deliveries' => $deliveries,
                'courierSummary' => $courierSummary,
                'kitchenSlots' => $kitchenSlots,
                'supplements' => $isCourier
                    ? CateringDeliverySupplement::query()->where('courier_id', $account->id)->whereNull('received_at')
                        ->with('receipt.dispatch.order.mandor:id,name')->oldest('id')->simplePaginate(15, ['*'], 'susulan')
                    : null,
            ])->header('Cache-Control', 'private, no-store');
        }

        $orders = $submissions->visibleTo($account)->with(['dispatchRecord.courier:id,name', 'dispatchRecord.receipt.review', 'dispatchRecord.receipt.shortfallClosure:id,receipt_id', 'dispatchRecord.receipt.supplement:id,receipt_id,received_at']);
        $isDemo = app()->environment(['local', 'testing']);
        if ($isDemo) {
            $orders->with([
                'demoInvoice' => fn ($q) => $q->withSum('payments', 'amount'),
                'demoCash:id,order_id,amount,payment_id',
            ]);
        }
        $isAdmin = $account->catering_role === 'admin';
        $adminSummary = null;
        $mandorDebtSummary = null;

        if ($isAdmin) {
            $orders->with([
                'mandor:id,name',
                'dispatchRecord.receipt.recipientConfirmation:id,receipt_id,confirmed_portions',
            ]);
            $adminSummary = [
                'pendingMandors' => User::query()->where('catering_role', 'mandor')->where('catering_active', false)->whereNull('catering_enabled_at')->count(),
                'pendingReviews' => CateringDeliveryReviewQueueController::queryForStatus('pending')->count(),
                'awaitingDispatch' => CateringOrder::query()->where('status', CateringOrder::FINALIZED)->whereNull('dispatched_at')->count(),
                'submittedOrders' => CateringOrder::query()->where('status', CateringOrder::SUBMITTED)->count(),
                'unpaidInvoices' => 0,
                'totalOutstanding' => 0,
                'pendingDeposits' => 0,
            ];
            if ($isDemo) {
                $demoInvoices = CateringDemoInvoice::query()->withSum('payments', 'amount')->get(['id', 'order_id', 'total']);
                foreach ($demoInvoices as $inv) {
                    $bal = max(0, $inv->total - (int) ($inv->payments_sum_amount ?? 0));
                    if ($bal > 0) {
                        $adminSummary['unpaidInvoices']++;
                        $adminSummary['totalOutstanding'] += $bal;
                    }
                }
                $adminSummary['pendingDeposits'] = DB::table('catering_demo_cash_collections')->whereNull('payment_id')->count();
            }
        } elseif ($isDemo) {
            $mandorInvoices = CateringDemoInvoice::query()
                ->whereHas('order', fn ($q) => $q->where('mandor_id', $account->id))
                ->withSum('payments', 'amount')
                ->get(['id', 'order_id', 'total', 'due_on']);
            $today = now('Asia/Jakarta')->startOfDay();
            $mandorDebtSummary = [
                'totalInvoices' => $mandorInvoices->count(),
                'unpaidCount' => 0,
                'overdueCount' => 0,
                'outstanding' => 0,
            ];
            foreach ($mandorInvoices as $inv) {
                $bal = max(0, $inv->total - (int) ($inv->payments_sum_amount ?? 0));
                if ($bal > 0) {
                    $mandorDebtSummary['unpaidCount']++;
                    $mandorDebtSummary['outstanding'] += $bal;
                    if ($inv->due_on !== null && $inv->due_on->lt($today)) {
                        $mandorDebtSummary['overdueCount']++;
                    }
                }
            }
        }

        $nextPackageSlot = null;
        if (! $isAdmin) {
            $base = now('Asia/Jakarta')->startOfDay();
            $today = $base->toDateString();
            $activeBySession = [];
            foreach (CateringOrder::MEAL_SESSIONS as $ms) {
                $activeBySession[$ms] = CateringDailyPackage::query()->availableForOrdering($ms)->exists();
            }
            if (in_array(true, $activeBySession, true)) {
                $orderedKeys = CateringOrder::query()
                    ->where('mandor_id', $account->id)
                    ->whereDate('service_date', '>=', $today)
                    ->get(['service_date', 'meal_session'])
                    ->map(fn (CateringOrder $o): string => $o->service_date->toDateString().'|'.$o->meal_session)
                    ->all();
                for ($offset = 0; $offset < 5 && $nextPackageSlot === null; $offset++) {
                    $d = $base->copy()->addDays($offset);
                    $dateStr = $d->toDateString();
                    foreach (CateringOrder::MEAL_SESSIONS as $ms) {
                        if ($activeBySession[$ms] && ! in_array($dateStr.'|'.$ms, $orderedKeys, true) && ! $sessions->isClosed($dateStr, $ms) && CateringOrderSubmissions::isBeforeAdditionCutoff($dateStr, $ms)) {
                            $nextPackageSlot = [
                                'service_date' => $dateStr,
                                'meal_session' => $ms,
                                'label' => $d->format('d/m/Y').' · '.ucfirst($ms),
                            ];
                            break;
                        }
                    }
                }
            }
        }

        return response()->view('catering.panel', [
            'account' => $account,
            'isAdmin' => $isAdmin,
            'isDemo' => $isDemo,
            'adminSummary' => $adminSummary,
            'mandorDebtSummary' => $mandorDebtSummary,
            'todayWib' => now('Asia/Jakarta')->startOfDay(),
            'orders' => $orders->paginate(25),
            'nextPackageSlot' => $nextPackageSlot,
            'mealSessions' => CateringOrder::MEAL_SESSIONS,
            'maxPortions' => CateringOrder::MAX_PORTIONS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreCateringOrderRequest $request, CateringOrderSubmissions $submissions): RedirectResponse
    {
        try {
            $submissions->submit($request->user(), $request->validated('service_date'), $request->validated('meal_session'), $request->integer('portions'), CateringOrderDestination::attributes($request->validated()));
        } catch (DomainException $exception) {
            return redirect()->route('catering.panel')->withErrors(['order' => $exception->getMessage()])->withInput($request->validated());
        }

        return redirect()->route('catering.panel')->with('order_notice', 'Pengajuan tersimpan. Pesanan belum final dan dapat terlihat di rekap sementara Dapur selama sesi terbuka.');
    }

    public function updateDestination(Request $request, CateringOrder $order): RedirectResponse
    {
        Gate::authorize('editDestination', $order);
        $data = $request->validate(CateringOrderDestination::rules(), CateringOrderDestination::messages());
        $updated = DB::transaction(function () use ($order, $data): bool {
            $current = CateringOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($current->dispatched_at !== null) {
                return false;
            }
            $current->update(CateringOrderDestination::attributes($data));

            return true;
        }, 3);
        $back = redirect()->route('catering.panel.orders.show', $order);

        return $updated ? $back->with('destination_notice', 'Tujuan pengantaran disimpan.')
            : $back->withErrors(['destination' => 'Kiriman sudah berangkat. Hubungi Admin jika tujuan perlu dikoreksi.']);
    }
}
