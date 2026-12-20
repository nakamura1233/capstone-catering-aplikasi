<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPackages;
use App\Domain\Orders\CateringRecapPublications;
use App\Http\Requests\CateringRecapFilters;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;

class CateringOrderRecapController extends Controller
{
    public function __invoke(Request $request, CateringMealSessions $sessions): View
    {
        Gate::authorize('viewRecap', CateringOrder::class);

        $clock = now('Asia/Jakarta');
        $today = $clock->toDateString();
        $tomorrow = $clock->copy()->addDay()->toDateString();
        $errors = $request->session()->get('errors', new ViewErrorBag);
        $rules = array_map(fn (array $rules): array => ['sometimes', ...$rules], CateringRecapFilters::rules());
        $validator = Validator::make($request->only('service_date', 'meal_session'), $rules, CateringRecapFilters::messages());
        $filters = $days = [];

        if ($validator->fails()) {
            $errors->put('default', $validator->errors());
        } else {
            $filters = $validator->validated();
            $dates = isset($filters['service_date']) ? [$filters['service_date']] : [$today, $tomorrow];
            $mealSessions = isset($filters['meal_session']) ? [$filters['meal_session']] : CateringOrder::MEAL_SESSIONS;
            foreach ($dates as $date) {
                foreach ($mealSessions as $mealSession) {
                    $days[$date][] = $this->slotSummary($date, $mealSession, $sessions);
                }
            }
        }

        return view('catering.recap', [
            'mealSessions' => CateringOrder::MEAL_SESSIONS,
            'filters' => $filters,
            'days' => $days,
            'today' => $today,
            'tomorrow' => $tomorrow,
            'errors' => $errors,
        ]);
    }

    private function slotSummary(string $date, string $mealSession, CateringMealSessions $sessions): array
    {
        $selected = ['service_date' => $date, 'meal_session' => $mealSession];
        $isClosed = $sessions->isClosed($date, $mealSession);
        $query = CateringOrder::query()->where($selected);
        $pending = $isClosed ? null : (clone $query)->where('status', CateringOrder::SUBMITTED)
            ->selectRaw('COUNT(*) AS orders_count, SUM(portions) AS portions_sum')->first();
        // Pengajuan belum final tidak dihitung sebagai rekap final.
        $orders = $query->where('status', CateringOrder::FINALIZED)
            ->with(['mandor:id,name', 'packageLines', 'dispatchRecord.courier:id,name'])
            ->orderBy('id')->get();
        $publications = $isClosed ? CateringRecapPublication::query()->where($selected)
            ->with('kitchenProgress')
            ->latest('version')->get(['id', 'version', 'total_portions', 'snapshot', 'published_at']) : collect();
        $latestPublication = $publications->first();
        $currentSnapshot = CateringRecapPublications::snapshotForOrders($orders);
        $needsRepublish = $isClosed && $orders->isNotEmpty()
            && ($latestPublication === null || $latestPublication->snapshot != $currentSnapshot);

        return [
            'selected' => $selected,
            'isClosed' => $isClosed,
            'submittedCount' => (int) $pending?->orders_count,
            'submittedPortions' => (int) $pending?->portions_sum,
            'orders' => $orders,
            'totalPortions' => $orders->sum('portions'),
            'packageSummary' => CateringRecapPackages::summarize($orders->map(fn (CateringOrder $order): array => [
                'portions' => $order->portions,
                'packages' => CateringRecapPackages::forOrder($order),
            ])),
            'publications' => $publications,
            'latestPublication' => $latestPublication,
            'needsRepublish' => $needsRepublish,
        ];
    }

    public function finalize(Request $request, CateringMealSessions $sessions, CateringOrderWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('finalizeSession', CateringOrder::class);
        $selected = $request->validate(CateringRecapFilters::rules(), CateringRecapFilters::messages());
        $redirect = redirect()->route('catering.panel.recap', $selected);

        try {
            $count = $sessions->finalize($request->user(), $selected['service_date'], $selected['meal_session'], $workflow);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['session' => $exception->getMessage()]);
        }

        return $redirect->with('recap_notice', "Sesi ditutup. {$count} pesanan difinalkan.");
    }

    public function publish(Request $request, CateringRecapPublications $publications): RedirectResponse
    {
        Gate::authorize('publishRecap', CateringOrder::class);
        $selected = $request->validate(CateringRecapFilters::rules(), CateringRecapFilters::messages());
        $redirect = redirect()->route('catering.panel.recap', $selected);

        try {
            $publication = $publications->publish($request->user(), $selected['service_date'], $selected['meal_session']);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['publication' => $exception->getMessage()]);
        }

        return $redirect->with('recap_notice', "Rekap terbitan {$publication->version} tersimpan. Pemakaian oleh Dapur belum dicatat.");
    }

    public function publication(CateringRecapPublication $publication): View
    {
        Gate::authorize('viewRecap', CateringOrder::class);

        return view('catering.recap-publication', [
            'publication' => $publication->load(
                'publisher:id,name',
                'firstUse.recorder:id,name',
                'kitchenProgress.starter:id,name',
                'kitchenProgress.completer:id,name'
            ),
            'packageSummary' => CateringRecapPackages::summarize($publication->snapshot),
        ]);
    }
}
