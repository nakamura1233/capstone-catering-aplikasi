<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringCreditReview;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Http\Requests\DecideCateringOrderAdditionRequest;
use App\Http\Requests\StoreCateringOrderAdditionRequest;
use App\Models\CateringOrder;
use App\Models\CateringOrderAddition;
use App\Models\CateringOrderPackageLine;
use App\Models\User;
use App\Support\CateringPackagePhotos;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CateringOrderAdditionPanelController extends Controller
{
    public function show(Request $request, CateringOrder $order, CateringOrderDispatches $dispatches): Response
    {
        Gate::authorize('view', $order);
        $isFinal = $order->status === CateringOrder::FINALIZED;
        $hasDeparted = $order->dispatched_at !== null;
        $hasPending = $order->additions()->where('status', CateringOrderAddition::PENDING)->exists();
        $isOwner = Gate::allows('requestAddition', $order);
        $canManageDispatch = Gate::allows('dispatchOrder', CateringOrder::class);
        $canPrepareDispatch = $isFinal && ! $hasDeparted && $canManageDispatch;
        $canReviewDelivery = Gate::allows('reviewDelivery', CateringOrder::class);
        $reviewRelations = $canReviewDelivery ? [
            'receipt.review.reviewer:id,name',
            'receipt.recipientConfirmation.recorder:id,name',
            'receipt.clarification.recorder:id,name',
            'receipt.supplement.courier:id,name',
            'receipt.shortfallClosure.closer:id,name',
        ] : ['receipt.review', 'receipt.shortfallClosure:id,receipt_id', 'receipt.supplement:id,receipt_id,received_at'];
        $dispatchRecord = $hasDeparted ? $order->dispatchRecord()->with(['publication:id,version', 'courier:id,name', ...$reviewRelations])->first() : null;
        $canDecideShortfall = $canReviewDelivery && $dispatchRecord !== null
            && $dispatchRecord->receipt?->canDecideShortfall($dispatchRecord->reference_portions);
        $dispatchPublication = $canPrepareDispatch ? $dispatches->currentPublicationFor($order) : null;
        $dispatchPublication?->load(['kitchenProgress.starter:id,name', 'kitchenProgress.completer:id,name']);
        $needsCourierList = ($canManageDispatch && $dispatchRecord && $dispatchRecord->courier_id === null)
            || ($canPrepareDispatch && $dispatchPublication !== null && $order->hasDeliveryDestination())
            || $canDecideShortfall;
        $couriers = $needsCourierList
            ? User::query()->where('catering_role', 'pengantar')->where('catering_active', true)->orderBy('name')->get(['id', 'name', 'email', 'phone'])
            : collect();

        $beforeAdditionCutoff = CateringOrderSubmissions::isBeforeAdditionCutoff($order->service_date->toDateString(), $order->meal_session);
        $additionCutoffLabel = CateringOrderSubmissions::additionCutoffLabel($order->meal_session);

        return response()->view('catering.order-detail', [
            'order' => $order->load(['mandor:id,name', 'packageLines.package:id,photo_path,name']),
            'additions' => $order->additions()->latest('id')->paginate(25),
            'isFinal' => $isFinal,
            'hasDeparted' => $hasDeparted,
            'hasPending' => $hasPending,
            'beforeAdditionCutoff' => $beforeAdditionCutoff,
            'additionCutoffLabel' => $additionCutoffLabel,
            'dispatchRecord' => $dispatchRecord,
            'canManageDispatch' => $canManageDispatch,
            'canReviewDelivery' => $canReviewDelivery,
            'canDecideShortfall' => $canDecideShortfall,
            'couriers' => $couriers,
            'canPrepareDispatch' => $canPrepareDispatch,
            'dispatchPublication' => $dispatchPublication,
            'isOwner' => $isOwner,
            'canDecide' => Gate::allows('decideAddition', CateringOrder::class),
            'canRequest' => $isOwner && ! CateringCreditReview::isHeld($request->user()) && $isFinal && ! $hasDeparted && ! $hasPending && $order->packageLines->isEmpty() && $beforeAdditionCutoff,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function linePhoto(CateringOrder $order, CateringOrderPackageLine $line): StreamedResponse
    {
        Gate::authorize('view', $order);
        abort_unless((int) $line->order_id === (int) $order->id, 404);

        return CateringPackagePhotos::response($line->photo_path);
    }

    public function store(StoreCateringOrderAdditionRequest $request, CateringOrder $order, CateringOrderWorkflow $workflow): RedirectResponse
    {
        try {
            $workflow->requestAddition($request->user(), $order->id, $request->integer('additional_portions'), $request->validated('reason'));
        } catch (DomainException|InvalidArgumentException $exception) {
            return redirect()->route('catering.panel.orders.show', $order)
                ->withErrors(['addition' => $exception->getMessage()])->withInput($request->validated());
        }

        return redirect()->route('catering.panel.orders.show', $order)
            ->with('addition_notice', 'Tambahan diajukan. Jumlah final belum berubah.');
    }

    public function decide(DecideCateringOrderAdditionRequest $request, CateringOrder $order, CateringOrderAddition $addition, CateringOrderWorkflow $workflow): RedirectResponse
    {
        $approve = $request->validated('decision') === 'approve';

        try {
            // Panel mungkin sudah terbuka sejak sebelum keberangkatan. Layanan
            // tetap membaca status terkini sebelum menerapkan persetujuan.
            $workflow->decideAddition($request->user(), $order->id, $addition->id, $approve, $request->validated('reason'));
        } catch (DomainException $exception) {
            return redirect()->route('catering.panel.orders.show', $order)
                ->withErrors(['addition' => $exception->getMessage()])->withInput($request->validated());
        }

        return redirect()->route('catering.panel.orders.show', $order)->with(
            'addition_notice',
            $approve ? 'Tambahan disetujui. Jumlah dan versi final diperbarui.' : 'Tambahan ditolak. Jumlah final tetap.',
        );
    }
}
