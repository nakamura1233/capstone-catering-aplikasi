<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringOrderDispatches;
use App\Models\CateringOrder;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CateringOrderDispatchController extends Controller
{
    public function __invoke(Request $request, CateringOrder $order, CateringOrderDispatches $dispatches, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('dispatchOrder', CateringOrder::class);
        $validated = $request->validate([
            'carried_portions' => ['required_without:carried_packages', 'prohibits:carried_packages', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'carried_packages' => ['required_without:carried_portions', 'array', 'min:1'],
            'carried_packages.*' => ['required', 'integer', 'min:0', 'max:'.CateringOrder::MAX_PORTIONS],
            'reference_version' => ['required', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'courier_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'carried_portions.*' => 'Isi porsi yang benar-benar dibawa dengan bilangan bulat positif yang valid.',
            'reference_version.*' => 'Acuan versi tidak valid. Buka ulang detail pesanan.',
            'courier_id.*' => 'Pilih akun Pengantar yang valid.',
        ]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);
        $courierId = isset($validated['courier_id']) ? (int) $validated['courier_id'] : null;

        try {
            $carried = isset($validated['carried_packages'])
                ? array_map(intval(...), $validated['carried_packages'])
                : (int) $validated['carried_portions'];
            DB::transaction(function () use ($request, $order, $dispatches, $deliveries, $carried, $validated, $courierId): void {
                $dispatches->dispatch($request->user(), $order->id, $carried, (int) $validated['reference_version']);
                if ($courierId !== null) {
                    $deliveries->assign($request->user(), $order->id, $courierId);
                }
            }, 3);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['dispatch' => $exception->getMessage()])->withInput($validated);
        }

        $notice = $courierId !== null
            ? 'Keberangkatan tercatat dan Pengantar ditugaskan. Kiriman langsung tampil di Panel Pengantar.'
            : 'Keberangkatan tercatat. Acuan final pesanan dibekukan.';

        return $redirect->with('dispatch_notice', $notice);
    }
}
