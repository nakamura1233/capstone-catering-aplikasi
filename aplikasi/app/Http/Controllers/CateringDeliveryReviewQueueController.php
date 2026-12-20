<?php

namespace App\Http\Controllers;

use App\Models\CateringDeliveryReceipt;
use App\Models\CateringDeliveryReview;
use App\Models\CateringOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CateringDeliveryReviewQueueController extends Controller
{
    public function __invoke(Request $request): View
    {
        Gate::authorize('reviewDelivery', CateringOrder::class);

        $filters = [
            'pending' => 'Menunggu pemeriksaan',
            'complete' => 'Paket lengkap',
            CateringDeliveryReview::FOLLOW_UP => 'Perlu tindak lanjut',
            CateringDeliveryReview::CHECKED => 'Sudah diperiksa',
            'supplement' => 'Susulan',
            'shortfall_closed' => 'Sisa ditutup',
        ];
        $input = $request->query('status', 'pending');
        $validStatus = is_string($input) && isset($filters[$input]);
        $status = $validStatus ? $input : 'pending';

        $counts = [];
        foreach (array_keys($filters) as $filterKey) {
            $counts[$filterKey] = self::queryForStatus($filterKey)->count();
        }

        // Antrean berawal dari catatan sampai, bukan daftar keberangkatan:
        // kiriman yang masih di jalan belum punya bahan untuk diperiksa.
        $receipts = self::queryForStatus($status)->with([
            'dispatch.order.mandor:id,name',
            'recipientConfirmation:id,receipt_id,confirmed_portions',
            'packageAcceptance:id,receipt_id',
        ]);
        if ($status === 'supplement') {
            $receipts->with('supplement:id,receipt_id,received_at');
        } elseif ($status === CateringDeliveryReview::FOLLOW_UP) {
            $receipts->withExists('clarification');
        }

        return view('catering.delivery-review-queue', [
            'filters' => $filters,
            'counts' => $counts,
            'status' => $status,
            'invalidStatus' => ! $validStatus,
            'receipts' => $receipts->orderBy('recorded_at')->orderBy('id')->simplePaginate(20)->appends(['status' => $status]),
        ]);
    }

    /** @return Builder<CateringDeliveryReceipt> */
    public static function queryForStatus(string $status): Builder
    {
        $receipts = CateringDeliveryReceipt::query();
        $recipientDisagrees = fn ($query) => $query->whereColumn('confirmed_portions', '!=', 'catering_delivery_receipts.received_portions');

        if ($status === 'pending') {
            return $receipts->doesntHave('review')->where(function ($query): void {
                $query->whereNull('received_packages')->orWhere(function ($packages): void {
                    $packages->doesntHave('shortfallClosure')->doesntHave('supplement')
                        ->whereHas('dispatch', fn ($dispatch) => $dispatch->whereColumn('reference_portions', '>', 'catering_delivery_receipts.received_portions'));
                });
            });
        }
        if ($status === 'complete') {
            return $receipts->whereNotNull('received_packages')
                ->whereHas('dispatch', fn ($dispatch) => $dispatch->whereColumn('reference_portions', '=', 'catering_delivery_receipts.received_portions'));
        }
        if ($status === CateringDeliveryReview::CHECKED) {
            return $receipts->whereHas('review', fn ($query) => $query->where('outcome', CateringDeliveryReview::CHECKED))
                ->whereDoesntHave('recipientConfirmation', $recipientDisagrees);
        }
        if ($status === 'supplement') {
            return $receipts->whereNotNull('received_packages')->has('supplement');
        }
        if ($status === 'shortfall_closed') {
            return $receipts->has('shortfallClosure')->whereDoesntHave('recipientConfirmation', $recipientDisagrees);
        }

        return $receipts->where(fn ($query) => $query->whereNull('received_packages')->orDoesntHave('supplement'))
            ->where(function ($query) use ($recipientDisagrees): void {
                // Konfirmasi yang berselisih membuka tindak lanjut tanpa menulis ulang pemeriksaan awal.
                $query->whereHas('review', fn ($review) => $review->where('outcome', CateringDeliveryReview::FOLLOW_UP))
                    ->orWhere(function ($reviewed) use ($recipientDisagrees): void {
                        $reviewed->whereHas('review', fn ($review) => $review->where('outcome', CateringDeliveryReview::CHECKED))
                            ->whereHas('recipientConfirmation', $recipientDisagrees);
                    });
            })->where(function ($query) use ($recipientDisagrees): void {
                // Konflik baru tetap perlu ditinjau; riwayat penutupan tidak dihapus.
                $query->doesntHave('shortfallClosure')->orWhereHas('recipientConfirmation', $recipientDisagrees);
            });
    }
}
