<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringOrderSubmissions;
use App\Http\Requests\StoreCateringOrderRequest;
use App\Http\Resources\CateringOrderResource;
use App\Support\CateringOrderDestination;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CateringOrderController extends Controller
{
    public function index(Request $request, CateringOrderSubmissions $submissions): AnonymousResourceCollection
    {
        return CateringOrderResource::collection($submissions->visibleTo($request->user())->paginate(25));
    }

    public function store(StoreCateringOrderRequest $request, CateringOrderSubmissions $submissions): JsonResponse
    {
        try {
            $order = $submissions->submit($request->user(), $request->validated('service_date'), $request->validated('meal_session'), $request->integer('portions'), CateringOrderDestination::attributes($request->validated()));
        } catch (DomainException $exception) {
            abort(409, $exception->getMessage());
        }

        return (new CateringOrderResource($order))->response()->setStatusCode(201);
    }
}
