<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringBillingPreview;
use App\Models\CateringOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CateringBillingPreviewController extends Controller
{
    public function __invoke(Request $request, CateringOrder $order, CateringBillingPreview $preview): Response|RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $isPackageOrder = $order->loadMissing('packageLines')->packageLines->isNotEmpty();
        if ($isPackageOrder && $request->isMethod('post')) {
            return redirect()->route('catering.panel.orders.billing-preview', $order);
        }

        $basis = $preview->forOrder($order);
        $unitPrice = null;
        $total = isset($basis['lines']) ? array_sum(array_column($basis['lines'], 'subtotal')) : null;

        if ($request->isMethod('post')) {
            if ($basis['portions'] === null) {
                return redirect()->route('catering.panel.orders.billing-preview', $order)
                    ->withErrors(['billing_preview' => $basis['basis']]);
            }

            $data = $request->validate(['unit_price' => ['required', 'integer', 'min:1', 'max:'.CateringBillingPreview::MAX_UNIT_PRICE]], [
                'unit_price.*' => 'Isi harga satuan dalam rupiah bulat antara 1 dan 1.000.000.',
            ]);
            $unitPrice = (int) $data['unit_price'];
            $total = $basis['portions'] * $unitPrice;
        }

        return response()->view('catering.billing-preview', [
            'order' => $order,
            'basis' => $basis,
            'isPackageOrder' => $isPackageOrder,
            'unitPrice' => $unitPrice,
            'total' => $total,
            'maxUnitPrice' => CateringBillingPreview::MAX_UNIT_PRICE,
        ])->header('Cache-Control', 'private, no-store');
    }
}
