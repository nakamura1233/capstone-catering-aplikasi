<?php

namespace App\Http\Controllers;

use App\Http\Requests\CateringRecapFilters;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CateringOversightController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewOversight', CateringOrder::class);

        $filters = $request->only('service_date', 'meal_session');
        if ($filters === []) {
            $filters = ['service_date' => now('Asia/Jakarta')->toDateString(), 'meal_session' => 'siang'];
        }
        $validation = Validator::make($filters, CateringRecapFilters::rules(), CateringRecapFilters::messages());
        $orders = null;
        $finalCount = 0;
        $recapVersion = null;
        if ($validation->passes()) {
            $slot = $validation->validated();
            $query = CateringOrder::query()->where($slot);
            $finalCount = (clone $query)->where('status', CateringOrder::FINALIZED)->count();
            $recapVersion = CateringRecapPublication::query()->where($slot)->max('version');
            $orders = $query->with([
                'mandor:id,name',
                'dispatchRecord:id,catering_order_id,reference_portions,carried_portions,package_snapshot',
                'dispatchRecord.receipt:id,dispatch_id,received_portions,received_packages',
                'dispatchRecord.receipt.review:id,receipt_id,outcome',
                'dispatchRecord.receipt.recipientConfirmation:id,receipt_id,confirmed_portions',
                'dispatchRecord.receipt.shortfallClosure:id,receipt_id',
                'dispatchRecord.receipt.supplement:id,receipt_id,portions,received_at',
            ])->orderBy('id')->paginate(20)->appends($slot);
        }

        return response()->view('catering.oversight', [
            'filters' => $filters,
            'filterErrors' => $validation->errors(),
            'mealSessions' => CateringOrder::MEAL_SESSIONS,
            'orders' => $orders,
            'finalCount' => $finalCount,
            'recapVersion' => $recapVersion,
        ])->header('Cache-Control', 'private, no-store');
    }
}
