<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringCreditReview;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Http\Requests\CateringRecapFilters;
use App\Models\CateringDailyPackage;
use App\Models\CateringOrder;
use App\Support\CateringOrderDestination;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class CateringPackageOrderController extends Controller
{
    public function index(Request $request, CateringMealSessions $sessions): View
    {
        Gate::authorize('create', CateringOrder::class);
        $today = now('Asia/Jakarta')->toDateString();
        $filters = $request->only('service_date', 'meal_session') + ['service_date' => $today, 'meal_session' => 'siang'];
        $validator = Validator::make($filters, CateringRecapFilters::rules(), CateringRecapFilters::messages());
        $slot = $validator->fails() ? null : $validator->validated();
        $isPastDate = $slot !== null && $slot['service_date'] < $today;
        $closed = $slot !== null && $sessions->isClosed($slot['service_date'], $slot['meal_session']);
        $held = CateringCreditReview::isHeld($request->user());
        $existingOrder = $slot === null ? null : CateringOrder::query()->where($slot)
            ->where('mandor_id', $request->user()->id)
            ->with('packageLines')
            ->first(['id', 'status', 'portions', 'finalized_at', 'dispatched_at']);

        $oldItems = $request->old('items');
        $oldPortions = [];
        if (is_array($oldItems)) {
            foreach ($oldItems as $item) {
                if (is_array($item) && is_scalar($item['package_id'] ?? null) && is_scalar($item['portions'] ?? null)) {
                    $oldPortions[(string) $item['package_id']] = $item['portions'];
                }
            }
        }

        $additionCutoffLabel = $slot === null ? null : CateringOrderSubmissions::additionCutoffLabel($slot['meal_session']);
        $beforeAdditionCutoff = $slot !== null && CateringOrderSubmissions::isBeforeAdditionCutoff($slot['service_date'], $slot['meal_session']);
        $existingHasPackageLines = $existingOrder !== null && $existingOrder->packageLines->isNotEmpty();
        $existingOrderLocked = $existingOrder !== null
            && ($closed || $existingOrder->status !== CateringOrder::SUBMITTED || $existingOrder->finalized_at !== null || $existingOrder->dispatched_at !== null);
        $canCreateNewOrder = $existingOrder === null && $slot !== null && ! $held && ! $isPastDate && ! $closed && $beforeAdditionCutoff;
        $canAddToExistingOrder = $existingOrder !== null
            && ! $held
            && ! $isPastDate
            && ! $existingOrderLocked
            && $beforeAdditionCutoff
            && $existingHasPackageLines;
        $existingLinesByPackage = $existingOrder === null
            ? collect()
            : $existingOrder->packageLines->keyBy('package_id');
        $existingPortionsByPackage = $existingLinesByPackage->map(fn ($line): int => $line->portions)->all();

        $availableSlots = collect();
        $activeBySession = [];
        foreach (CateringOrder::MEAL_SESSIONS as $ms) {
            $activeBySession[$ms] = CateringDailyPackage::query()->availableForOrdering($ms)->exists();
        }

        // Katalog tetap tampil walau Mandor sudah memesan, sesi ditutup, atau melewati cutoff WIB.
        $shouldShowPackages = $slot !== null && ! $isPastDate && ! $held;
        $currentPackages = $shouldShowPackages
            ? CateringDailyPackage::query()->availableForOrdering($slot['meal_session'])->orderBy('name')->get()
            : collect();

        $changedExistingPackageIds = [];
        if ($canAddToExistingOrder) {
            foreach ($currentPackages as $pkg) {
                $existingLine = $existingLinesByPackage->get($pkg->id);
                if ($existingLine !== null && (
                    $existingLine->name !== $pkg->name
                    || $existingLine->contents !== $pkg->contents
                    || $existingLine->unit_price !== $pkg->unit_price
                    || $existingLine->photo_path !== $pkg->photo_path
                )) {
                    $changedExistingPackageIds[$pkg->id] = true;
                }
            }
        }
        $hasAddablePackage = $canAddToExistingOrder
            && $currentPackages->contains(fn (CateringDailyPackage $pkg): bool => ! isset($changedExistingPackageIds[$pkg->id]));

        if (! $held && ($isPastDate || $existingOrder !== null || $closed || ! $beforeAdditionCutoff || $currentPackages->isEmpty())) {
            $orderedKeys = CateringOrder::query()
                ->where('mandor_id', $request->user()->id)
                ->whereDate('service_date', '>=', $today)
                ->get(['service_date', 'meal_session'])
                ->map(fn (CateringOrder $o): string => $o->service_date->toDateString().'|'.$o->meal_session)
                ->all();
            $base = now('Asia/Jakarta')->startOfDay();
            for ($offset = 0; $offset < 4 && $availableSlots->count() < 4; $offset++) {
                $d = $base->copy()->addDays($offset);
                $dateStr = $d->toDateString();
                foreach (CateringOrder::MEAL_SESSIONS as $ms) {
                    if (! $activeBySession[$ms]) {
                        continue;
                    }
                    $isCurrent = $slot !== null && $slot['service_date'] === $dateStr && $slot['meal_session'] === $ms;
                    if (! $isCurrent && ! in_array($dateStr.'|'.$ms, $orderedKeys, true) && ! $sessions->isClosed($dateStr, $ms) && CateringOrderSubmissions::isBeforeAdditionCutoff($dateStr, $ms)) {
                        $availableSlots->push(['service_date' => $dateStr, 'meal_session' => $ms, 'label' => $d->format('d/m/Y').' · '.ucfirst($ms)]);
                    }
                }
            }
        }

        return view('catering.package-order', [
            'filterDate' => $validator->errors()->has('service_date') ? $today : $filters['service_date'],
            'filterSession' => $validator->errors()->has('meal_session') ? 'siang' : $filters['meal_session'],
            'existingOrder' => $existingOrder,
            'existingHasPackageLines' => $existingHasPackageLines,
            'existingOrderLocked' => $existingOrderLocked,
            'existingPortionsByPackage' => $existingPortionsByPackage,
            'changedExistingPackageIds' => $changedExistingPackageIds,
            'canCreateNewOrder' => $canCreateNewOrder,
            'canAddToExistingOrder' => $canAddToExistingOrder,
            'hasAddablePackage' => $hasAddablePackage,
            'beforeAdditionCutoff' => $beforeAdditionCutoff,
            'additionCutoffLabel' => $additionCutoffLabel,
            'availableSlots' => $availableSlots,
            'slot' => $slot,
            'isPastDate' => $isPastDate,
            'closed' => $closed,
            'held' => $held,
            'filterError' => $validator->errors()->first(),
            'mealSessions' => CateringOrder::MEAL_SESSIONS,
            'oldPortions' => $oldPortions,
            'packages' => $currentPackages,
        ]);
    }

    public function store(Request $request, CateringOrderSubmissions $submissions): RedirectResponse
    {
        Gate::authorize('create', CateringOrder::class);
        $today = now('Asia/Jakarta')->toDateString();
        $isAddition = $request->has('expected_portions');
        $slotRules = CateringRecapFilters::rules();
        $slotRules['service_date'] = ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today];
        $rules = $slotRules + [
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:package_id,fingerprint,portions'],
            'items.*.package_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.fingerprint' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'items.*.portions' => ['nullable', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
        ];
        if ($isAddition) {
            $rules['expected_portions'] = ['required', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS];
        } else {
            $rules += CateringOrderDestination::rules();
        }

        $data = $request->validate($rules, CateringRecapFilters::messages() + CateringOrderDestination::messages() + [
            'service_date.after_or_equal' => 'Pesanan baru tidak dapat dibuat untuk tanggal yang sudah lewat.',
            'items.*.portions.*' => 'Isi jumlah paket dengan bilangan bulat positif atau kosongkan jika tidak dipilih.',
        ]);

        $items = [];
        foreach ($data['items'] as $item) {
            if (isset($item['portions'])) {
                $items[] = ['package_id' => (int) $item['package_id'], 'fingerprint' => $item['fingerprint'], 'portions' => (int) $item['portions']];
            }
        }
        $slot = ['service_date' => $data['service_date'], 'meal_session' => $data['meal_session']];
        $backToMenu = redirect()->route('catering.panel.package-order', $slot);
        $destinationInput = $isAddition ? [] : $request->only('delivery_address', 'delivery_map_url', 'delivery_phone');
        if ($items === []) {
            return $backToMenu->withErrors(['items' => 'Isi jumlah untuk minimal satu paket.'])->withInput($destinationInput);
        }

        try {
            if ($isAddition) {
                $submissions->addPackages($request->user(), $slot['service_date'], $slot['meal_session'], (int) $data['expected_portions'], $items);
            } else {
                $submissions->submitPackages($request->user(), $slot['service_date'], $slot['meal_session'], $items, CateringOrderDestination::attributes($data));
            }
        } catch (DomainException $exception) {
            return $backToMenu->withErrors(['order' => $exception->getMessage()])->withInput($destinationInput + ['items' => $items]);
        }

        $sessionLabel = ucfirst($slot['meal_session']);
        $notice = $isAddition
            ? "Tambahan paket {$sessionLabel} tanggal {$slot['service_date']} masuk ke pesanan yang sama dan langsung terlihat di rekap sementara Dapur."
            : "Pesanan {$sessionLabel} tanggal {$slot['service_date']} tersimpan. Pesanan belum final dan dapat terlihat di rekap sementara Dapur selama sesi terbuka.";

        return redirect()->route('catering.panel')->with('order_notice', $notice);
    }
}
