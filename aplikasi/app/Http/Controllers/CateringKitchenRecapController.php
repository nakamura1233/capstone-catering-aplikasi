<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringRecapPackages;
use App\Http\Requests\CateringRecapFilters;
use App\Models\CateringDailyPackage;
use App\Models\CateringKitchenProgress;
use App\Models\CateringOrder;
use App\Models\CateringOrderPackageLine;
use App\Models\CateringRecapPublication;
use App\Support\CateringPackagePhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CateringKitchenRecapController extends Controller
{
    public function __invoke(Request $request, CateringMealSessions $sessions): Response
    {
        Gate::authorize('viewKitchenRecap', CateringOrder::class);

        $clock = now('Asia/Jakarta');
        $today = $clock->toDateString();
        $tomorrow = $clock->copy()->addDay()->toDateString();
        $yesterday = $clock->copy()->subDay()->toDateString();
        $filters = $request->only('service_date', 'meal_session') + ['service_date' => $today, 'meal_session' => 'siang'];
        $errors = $request->session()->get('errors', new ViewErrorBag);
        $selected = null;
        $publication = null;
        $temporary = null;

        $validator = Validator::make($filters, CateringRecapFilters::rules(), CateringRecapFilters::messages());
        if ($validator->fails()) {
            $errors = new ViewErrorBag;
            $errors->put('default', $validator->errors());
        } else {
            $selected = $validator->validated();
            [$publication, $temporary] = DB::transaction(function () use ($selected, $sessions): array {
                // Baca status dan isi dalam satu snapshot MySQL tanpa mengunci pengajuan.
                if ($sessions->isClosed($selected['service_date'], $selected['meal_session'])) {
                    return [
                        CateringRecapPublication::query()
                            ->where($selected)
                            ->with(['kitchenProgress.starter:id,name', 'kitchenProgress.completer:id,name'])
                            ->latest('version')
                            ->first(),
                        null,
                    ];
                }

                $orders = CateringOrder::query()->where($selected)->where('status', CateringOrder::SUBMITTED)
                    ->with('packageLines')->get();
                $rows = $orders->map(fn (CateringOrder $order): array => [
                    'portions' => $order->portions,
                    'packages' => CateringRecapPackages::forOrder($order),
                ]);

                return [null, ['total' => $rows->sum('portions'), 'summary' => CateringRecapPackages::summarize($rows)]];
            });
        }

        $packageSummary = CateringRecapPackages::summarize($publication?->snapshot ?? []);
        $activeSummary = $publication !== null ? $packageSummary : ($temporary['summary'] ?? ['packages' => [], 'withoutDetails' => 0]);

        $summaryPhotoUrls = [];
        $orderLinePhotoUrls = [];
        if ($selected !== null && $activeSummary['packages'] !== []) {
            $slotLines = CateringOrderPackageLine::query()
                ->whereHas('order', fn ($q) => $q->where($selected))
                ->whereNotNull('photo_path')
                ->orderBy('id')
                ->get(['id', 'order_id', 'package_id', 'name', 'contents', 'photo_path']);

            foreach ($slotLines as $line) {
                $url = route('catering.panel.kitchen.line-photo', $line->id);
                $orderLinePhotoUrls[$line->order_id.':'.$line->package_id] = $url;
                $groupKey = md5(serialize([$line->package_id, $line->name, $line->contents]));
                $summaryPhotoUrls[$groupKey] ??= $url;
            }
        }

        $activeMenuReference = collect();
        if ($selected !== null && $activeSummary['packages'] === [] && $activeSummary['withoutDetails'] > 0) {
            $activeMenuReference = CateringDailyPackage::query()
                ->where('active', true)
                ->forMealSession($selected['meal_session'])
                ->orderBy('name')
                ->get(['id', 'name', 'contents', 'photo_path'])
                ->map(fn (CateringDailyPackage $pkg): array => [
                    'id' => $pkg->id,
                    'name' => $pkg->name,
                    'contents' => $pkg->contents,
                    'photo_url' => $pkg->photo_path !== null ? route('catering.panel.packages.photo', $pkg->id) : null,
                ]);
        }

        $otherActiveSlots = collect();
        if ($selected !== null) {
            foreach ([$today, $tomorrow, $yesterday] as $d) {
                foreach (CateringOrder::MEAL_SESSIONS as $ms) {
                    if ($d === $selected['service_date'] && $ms === $selected['meal_session']) {
                        continue;
                    }
                    $slotFilter = ['service_date' => $d, 'meal_session' => $ms];
                    $pub = CateringRecapPublication::query()->where($slotFilter)->latest('version')->first(['id']);
                    if ($pub !== null) {
                        $otherActiveSlots->push([
                            'service_date' => $d,
                            'meal_session' => $ms,
                            'label' => Carbon::parse($d)->format('d/m/Y').' · '.ucfirst($ms),
                            'badge' => 'Rekap final',
                        ]);

                        continue;
                    }
                    if (! $sessions->isClosed($d, $ms)) {
                        $hasOpen = CateringOrder::query()->where($slotFilter)->where('status', CateringOrder::SUBMITTED)->exists();
                        if ($hasOpen) {
                            $otherActiveSlots->push([
                                'service_date' => $d,
                                'meal_session' => $ms,
                                'label' => Carbon::parse($d)->format('d/m/Y').' · '.ucfirst($ms),
                                'badge' => 'Sesi terbuka',
                            ]);
                        }
                    }
                }
            }
        }

        return response()->view('catering.kitchen-recap', [
            'mealSessions' => CateringOrder::MEAL_SESSIONS,
            'today' => $today,
            'tomorrow' => $tomorrow,
            'filterDate' => $validator->errors()->has('service_date') ? $today : $filters['service_date'],
            'filterSession' => $validator->errors()->has('meal_session') ? 'siang' : $filters['meal_session'],
            'selected' => $selected,
            'publication' => $publication,
            'packageSummary' => $packageSummary,
            'summaryPhotoUrls' => $summaryPhotoUrls,
            'orderLinePhotoUrls' => $orderLinePhotoUrls,
            'activeMenuReference' => $activeMenuReference,
            'otherActiveSlots' => $otherActiveSlots,
            'temporary' => $temporary,
            'errors' => $errors,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function linePhoto(CateringOrderPackageLine $line): StreamedResponse
    {
        Gate::authorize('viewKitchenRecap', CateringOrder::class);

        return CateringPackagePhotos::response($line->photo_path);
    }

    public function updateProgress(Request $request, CateringRecapPublication $publication): RedirectResponse
    {
        Gate::authorize('viewKitchenRecap', CateringOrder::class);

        $data = $request->validate([
            'stage' => ['required', 'string', Rule::in([CateringKitchenProgress::STATUS_COOKING, CateringKitchenProgress::STATUS_READY])],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [
            'stage.*' => 'Pilih status produksi Dapur yang valid.',
            'notes.*' => 'Catatan Dapur maksimal 300 karakter.',
        ]);

        $now = now('Asia/Jakarta');
        $actor = $request->user();
        $stage = $data['stage'];
        $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;

        $notice = DB::transaction(function () use ($publication, $actor, $stage, $notes, $now): string {
            $progress = CateringKitchenProgress::query()->where('publication_id', $publication->id)->lockForUpdate()->first();

            if ($stage === CateringKitchenProgress::STATUS_COOKING) {
                if ($progress === null) {
                    CateringKitchenProgress::query()->create([
                        'publication_id' => $publication->id,
                        'status' => CateringKitchenProgress::STATUS_COOKING,
                        'started_by' => $actor->id,
                        'started_at' => $now,
                        'notes' => $notes,
                    ]);

                    return "Terbitan {$publication->version} dikonfirmasi diterima Dapur. Status: Sedang dimasak.";
                }

                return $progress->status === CateringKitchenProgress::STATUS_READY
                    ? "Terbitan {$publication->version} sudah ditandai siap diantar."
                    : "Terbitan {$publication->version} sudah dalam status sedang dimasak.";
            }

            if ($progress === null) {
                CateringKitchenProgress::query()->create([
                    'publication_id' => $publication->id,
                    'status' => CateringKitchenProgress::STATUS_READY,
                    'started_by' => $actor->id,
                    'started_at' => $now,
                    'ready_by' => $actor->id,
                    'ready_at' => $now,
                    'notes' => $notes,
                ]);
            } elseif ($progress->status !== CateringKitchenProgress::STATUS_READY) {
                $progress->update([
                    'status' => CateringKitchenProgress::STATUS_READY,
                    'ready_by' => $actor->id,
                    'ready_at' => $now,
                    'notes' => $notes ?? $progress->notes,
                ]);
            }

            return "Terbitan {$publication->version} ditandai selesai dimasak & siap diantar.";
        }, 3);

        return redirect()
            ->route('catering.panel.kitchen.recap', [
                'service_date' => $publication->service_date,
                'meal_session' => $publication->meal_session,
            ])
            ->with('kitchen_notice', $notice);
    }
}
