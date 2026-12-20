<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringDeliverySupplements;
use App\Models\CateringOrder;
use App\Support\CateringDeliveryPhotos;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CateringDeliverySupplementController extends Controller
{
    public function store(Request $request, CateringOrder $order, CateringDeliverySupplements $supplements): RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate(['courier_id' => ['required', 'integer', 'min:1']]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $supplements->schedule($request->user(), $order->id, (int) $data['courier_id']);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['supplement' => $exception->getMessage()]);
        }

        return $redirect->with('delivery_notice', 'Susulan ditugaskan. Jumlah sampai belum berubah.');
    }

    public function closeShortfall(Request $request, CateringOrder $order, CateringDeliverySupplements $supplements): RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $reasonRule = $order->packageLines()->exists() ? 'nullable' : 'required';
        $data = $request->validate(['closure_reason' => [$reasonRule, 'string', 'max:500']], [
            'closure_reason.*' => 'Isi alasan penutupan sisa, maksimal 500 karakter.',
        ]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $supplements->closeUnsent($request->user(), $order->id, $data['closure_reason'] ?? 'Susulan tidak dapat dipenuhi.');
        } catch (DomainException $exception) {
            return $redirect->withErrors(['shortfall' => $exception->getMessage()])->withInput($data);
        }

        return $redirect->with('delivery_notice', 'Sisa porsi ditutup tanpa susulan. Belum ada tagihan yang diterbitkan.');
    }

    public function complete(Request $request, string $supplement, CateringDeliverySupplements $supplements): RedirectResponse
    {
        Gate::authorize('completeDelivery', CateringOrder::class);
        $data = $request->validate([
            'received_portions' => ['required_without:received_packages', 'prohibits:received_packages', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'received_packages' => ['required_without:received_portions', 'array', 'min:1'],
            'received_packages.*' => ['required', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'delivery_photo' => CateringDeliveryPhotos::RULES,
        ], ['delivery_photo.*' => 'Tambahkan foto susulan JPG, PNG, atau WebP (maksimal 2 MB).']);
        $redirect = redirect()->route('catering.panel');

        try {
            $received = isset($data['received_packages']) ? array_map(intval(...), $data['received_packages']) : (int) $data['received_portions'];
            CateringDeliveryPhotos::record($data['delivery_photo'] ?? null, fn (?string $path) => $supplements->complete($request->user(), (int) $supplement, $received, $path));
        } catch (DomainException $exception) {
            return $redirect->withErrors(['supplement' => $exception->getMessage()]);
        }

        return $redirect->with('delivery_notice', 'Susulan dicatat sampai. Catatan pengantaran awal tetap tersimpan.');
    }
}
