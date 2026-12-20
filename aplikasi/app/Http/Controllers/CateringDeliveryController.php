<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringDeliveries;
use App\Models\CateringDeliveryReview;
use App\Models\CateringOrder;
use App\Support\CateringDeliveryPhotos;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CateringDeliveryController extends Controller
{
    public function assign(Request $request, CateringOrder $order, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('dispatchOrder', CateringOrder::class);
        $data = $request->validate(['courier_id' => ['required', 'integer', 'min:1']]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $deliveries->assign($request->user(), $order->id, (int) $data['courier_id']);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['delivery' => $exception->getMessage()]);
        }

        return $redirect->with('delivery_notice', 'Tujuan ini ditugaskan kepada Pengantar.');
    }

    public function confirmRecipient(Request $request, CateringOrder $order, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate([
            'recipient_label' => ['required', 'string', 'max:120'],
            'confirmed_portions' => ['required', 'integer', 'min:0', 'max:'.CateringOrder::MAX_PORTIONS],
            'source_note' => ['required', 'string', 'max:500'],
        ], [
            'recipient_label.*' => 'Isi nama atau sebutan penerima, maksimal 120 karakter.',
            'confirmed_portions.*' => 'Isi jumlah menurut penerima dengan bilangan bulat yang valid.',
            'source_note.*' => 'Isi dasar konfirmasi, maksimal 500 karakter.',
        ]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $deliveries->recordRecipientConfirmation($request->user(), $order->id, $data['recipient_label'], (int) $data['confirmed_portions'], $data['source_note']);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['recipient_confirmation' => $exception->getMessage()])->withInput($data);
        }

        return $redirect->with('delivery_notice', 'Konfirmasi penerima dicatat. Belum ada keputusan tagihan.');
    }

    public function review(Request $request, CateringOrder $order, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate([
            'outcome' => ['required', 'string', Rule::in([CateringDeliveryReview::CHECKED, CateringDeliveryReview::FOLLOW_UP])],
            'notes' => [$order->packageLines()->exists() ? 'required_unless:outcome,checked' : 'required', 'nullable', 'string', 'max:500'],
        ], [
            'outcome.*' => 'Pilih hasil pemeriksaan.',
            'notes.*' => 'Isi catatan pemeriksaan, maksimal 500 karakter.',
        ]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $deliveries->review($request->user(), $order->id, $data['outcome'], $data['notes'] ?? '');
        } catch (DomainException $exception) {
            return $redirect->withErrors(['review' => $exception->getMessage()])->withInput($data);
        }

        return $redirect->with('delivery_notice', 'Pemeriksaan dicatat. Belum ada keputusan tagihan.');
    }

    public function clarify(Request $request, CateringOrder $order, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $data = $request->validate(['clarification_note' => ['required', 'string', 'max:500']], [
            'clarification_note.*' => 'Isi hasil klarifikasi, maksimal 500 karakter.',
        ]);
        $redirect = redirect()->route('catering.panel.orders.show', $order);

        try {
            $deliveries->recordClarification($request->user(), $order->id, $data['clarification_note']);
        } catch (DomainException $exception) {
            return $redirect->withErrors(['clarification' => $exception->getMessage()])->withInput($data);
        }

        return $redirect->with('delivery_notice', 'Hasil klarifikasi dicatat. Status tindak lanjut dan tagihan tidak berubah.');
    }

    public function photo(CateringOrder $order, string $stage): StreamedResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        $receipt = $order->dispatchRecord()->with('receipt.supplement')->first()?->receipt;
        $path = $stage === 'awal' ? $receipt?->photo_path : $receipt?->supplement?->photo_path;

        return CateringDeliveryPhotos::response($path);
    }

    public function complete(Request $request, string $dispatch, CateringDeliveries $deliveries): RedirectResponse
    {
        Gate::authorize('completeDelivery', CateringOrder::class);
        $data = $request->validate([
            'received_portions' => ['required_without:received_packages', 'prohibits:received_packages', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'received_packages' => ['required_without:received_portions', 'array', 'min:1'],
            'received_packages.*' => ['required', 'integer', 'min:0', 'max:'.CateringOrder::MAX_PORTIONS],
            'discrepancy_note' => ['nullable', 'string', 'max:300'],
            'delivery_photo' => CateringDeliveryPhotos::RULES,
        ], [
            'received_portions.*' => 'Isi jumlah sampai dengan bilangan bulat positif yang valid.',
            'discrepancy_note.*' => 'Isi catatan selisih dalam teks, maksimal 300 karakter.',
            'delivery_photo.*' => 'Tambahkan foto serah terima JPG, PNG, atau WebP (maksimal 2 MB).',
        ]);
        $redirect = redirect()->route('catering.panel');

        try {
            $received = isset($data['received_packages']) ? array_map(intval(...), $data['received_packages']) : (int) $data['received_portions'];
            CateringDeliveryPhotos::record($data['delivery_photo'] ?? null, fn (?string $path) => $deliveries->complete($request->user(), (int) $dispatch, $received, $data['discrepancy_note'] ?? null, $path));
        } catch (DomainException $exception) {
            unset($data['delivery_photo']);

            return $redirect->withErrors(['delivery' => $exception->getMessage()])->withInput($data + ['receipt_form' => $dispatch]);
        }

        $notice = isset($data['received_packages']) ? 'Jumlah paket sampai dicatat untuk tujuan ini.' : 'Penerimaan dicatat untuk tujuan ini. Menunggu pemeriksaan Admin.';

        return $redirect->with('delivery_notice', $notice);
    }
}
