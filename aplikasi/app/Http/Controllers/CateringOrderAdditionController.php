<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Http\Requests\DecideCateringOrderAdditionRequest;
use App\Http\Requests\StoreCateringOrderAdditionRequest;
use App\Http\Resources\CateringOrderAdditionResource;
use App\Models\CateringOrder;
use App\Models\CateringOrderAddition;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CateringOrderAdditionController extends Controller
{
    public function index(CateringOrder $order): AnonymousResourceCollection
    {
        Gate::authorize('view', $order);

        return CateringOrderAdditionResource::collection($order->additions()->latest('id')->paginate(25));
    }

    public function store(StoreCateringOrderAdditionRequest $request, CateringOrder $order, CateringOrderWorkflow $workflow): JsonResponse
    {
        try {
            $addition = $workflow->requestAddition($request->user(), $order->id, $request->integer('additional_portions'), $request->validated('reason'));
        } catch (DomainException $exception) {
            abort(409, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['additional_portions' => $exception->getMessage()]);
        }

        return (new CateringOrderAdditionResource($addition))->response()->setStatusCode(201);
    }

    public function decide(DecideCateringOrderAdditionRequest $request, CateringOrder $order, CateringOrderAddition $addition, CateringOrderWorkflow $workflow): CateringOrderAdditionResource
    {
        try {
            // Walau rute sudah menautkan tambahan ke pesanan, layanan membaca ulang
            // keadaan keduanya dalam transaksi; data dari layar bisa sudah tertinggal.
            $decision = $workflow->decideAddition($request->user(), $order->id, $addition->id, $request->validated('decision') === 'approve', $request->validated('reason'));
        } catch (DomainException $exception) {
            abort(409, $exception->getMessage());
        }

        return new CateringOrderAdditionResource($decision);
    }
}
