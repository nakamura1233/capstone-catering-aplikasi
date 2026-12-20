<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringPackageArrival;
use App\Models\CateringDeliveryReceipt;
use App\Models\CateringOrder;
use App\Models\CateringPackageAcceptance;
use App\Support\CateringDeliveryPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CateringPackageAcceptanceController extends Controller
{
    public function __invoke(Request $request, CateringOrder $order): Response|RedirectResponse
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);
        abort_if($order->loadMissing('packageLines')->packageLines->isEmpty(), 404);
        $query = $order->dispatchRecord()->with(['receipt.supplement', 'receipt.shortfallClosure', 'receipt.packageAcceptance.recorder:id,name']);

        if ($request->isMethod('post')) {
            $method = $request->validate(['evidence_method' => ['sometimes', 'string', 'in:photos,recipient_reference']])['evidence_method'] ?? CateringPackageAcceptance::RECIPIENT_REFERENCE;
            $photos = $method === CateringPackageAcceptance::PHOTOS;
            $data = $photos ? [] : $request->validate([
                'recipient_label' => ['required', 'string', 'max:120'],
                'source_note' => ['required', 'string', 'max:500'],
                'quantities_match' => ['accepted'],
            ], [
                'recipient_label.*' => 'Isi nama atau sebutan Mandor atau wakil yang mengonfirmasi.',
                'source_note.*' => 'Isi rujukan bukti penerimaan (maksimal 500 karakter).',
                'quantities_match.*' => 'Pastikan jumlah tiap paket pada bukti cocok sebelum mencatat.',
            ]);
            $error = DB::transaction(function () use ($query, $order, $request, $data, $method, $photos): ?string {
                // Gunakan kunci keberangkatan yang sama dengan pencatatan sampai dan keputusan sisa.
                $dispatch = $query->lockForUpdate()->first();
                if ($dispatch?->receipt?->packageAcceptance !== null) {
                    return 'Bukti penerimaan untuk pesanan ini sudah tercatat.';
                }
                ['quantities' => $quantities, 'basis' => $reason] = CateringPackageArrival::forDispatch($order, $dispatch);
                if ($quantities === null) {
                    return $reason;
                }

                $receipt = $dispatch->receipt;
                if ($photos && ! $this->photosAvailable($receipt)) {
                    return 'Foto kiriman yang dipakai untuk pengesahan belum lengkap atau tidak tersedia.';
                }

                // Pengesahan Admin menyimpan jenis bukti dan angka saat itu, bukan tanda tangan penerima.
                $receipt->packageAcceptance()->create([
                    'recorded_by' => $request->user()->id,
                    'evidence_method' => $method,
                    'recipient_label' => $data['recipient_label'] ?? 'Tidak dicatat',
                    'source_note' => $data['source_note'] ?? 'Foto serah terima diperiksa Admin.',
                    'packages' => CateringPackageArrival::lines($order, $quantities),
                    'recorded_at' => now(),
                ]);

                return null;
            }, 3);

            $redirect = redirect()->route('catering.panel.orders.package-acceptance', $order);

            return $error === null
                ? $redirect->with('package_acceptance_notice', 'Bukti penerimaan dicatat oleh Admin. Tidak ada tagihan yang diterbitkan.')
                : $redirect->withErrors(['package_acceptance' => $error]);
        }

        $dispatch = $query->first();
        ['quantities' => $quantities, 'basis' => $basis] = CateringPackageArrival::forDispatch($order, $dispatch);

        return response()->view('catering.package-acceptance', [
            'order' => $order,
            'acceptance' => $dispatch?->receipt?->packageAcceptance,
            'receipt' => $dispatch?->receipt,
            'photosAvailable' => $quantities !== null && $this->photosAvailable($dispatch?->receipt),
            'lines' => $quantities === null ? null : CateringPackageArrival::lines($order, $quantities),
            'basis' => $basis,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function photosAvailable(?CateringDeliveryReceipt $receipt): bool
    {
        return CateringDeliveryPhotos::exists($receipt?->photo_path)
            && ($receipt->supplement === null || CateringDeliveryPhotos::exists($receipt->supplement->photo_path));
    }
}
