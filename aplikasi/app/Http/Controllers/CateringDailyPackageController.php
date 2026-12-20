<?php

namespace App\Http\Controllers;

use App\Domain\Orders\CateringCreditReview;
use App\Models\CateringDailyPackage;
use App\Models\CateringOrder;
use App\Models\CateringOrderPackageLine;
use App\Support\CateringPackagePhotos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CateringDailyPackageController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-catering-menu');
        $filter = $request->query('sesi');
        $validFilter = is_string($filter) && isset(CateringDailyPackage::SESSION_OPTIONS[$filter]) ? $filter : null;

        $query = CateringDailyPackage::query();
        if ($validFilter !== null) {
            $query->where('meal_session', $validFilter);
        }

        return view('catering.daily-packages', [
            'sessionOptions' => CateringDailyPackage::SESSION_OPTIONS,
            'activeFilter' => $validFilter,
            'packages' => $query->orderByDesc('active')->orderBy('name')->simplePaginate(24)->appends(array_filter(['sesi' => $validFilter])),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-catering-menu');
        $data = $request->validate($this->fieldRules(), $this->fieldMessages());
        $fields = [
            'service_date' => null,
            'meal_session' => $data['meal_session'] ?? CateringDailyPackage::SESSION_ALL,
            'name' => $data['name'],
            'contents' => $data['contents'],
            'unit_price' => (int) $data['unit_price'],
            'active' => true,
        ];
        $back = redirect()->route('catering.panel.packages');

        try {
            CateringPackagePhotos::record($request->file('package_photo'), fn (?string $path) => CateringDailyPackage::query()
                ->create($fields + ['photo_path' => $path]));
        } catch (UniqueConstraintViolationException) {
            return $back->withErrors(['name' => 'Nama paket ini sudah ada di katalog menu.'])->withInput($request->only('name', 'contents', 'unit_price', 'meal_session'));
        }

        return $back->with('menu_notice', 'Paket menu ditambahkan dan langsung aktif untuk pesanan baru.');
    }

    public function edit(CateringDailyPackage $package): View
    {
        Gate::authorize('manage-catering-menu');

        return view('catering.daily-package-edit', [
            'package' => $package,
            'sessionOptions' => CateringDailyPackage::SESSION_OPTIONS,
        ]);
    }

    public function update(Request $request, CateringDailyPackage $package): RedirectResponse
    {
        Gate::authorize('manage-catering-menu');
        $data = $request->validate($this->fieldRules() + ['remove_package_photo' => ['sometimes', 'boolean']], $this->fieldMessages());
        $fields = [
            'meal_session' => $data['meal_session'] ?? $package->meal_session,
            'name' => $data['name'],
            'contents' => $data['contents'],
            'unit_price' => (int) $data['unit_price'],
        ];
        $remove = $request->boolean('remove_package_photo');

        try {
            $oldPath = CateringPackagePhotos::record($request->file('package_photo'), fn (?string $path) => DB::transaction(function () use ($package, $fields, $path, $remove): ?string {
                $current = CateringDailyPackage::query()->lockForUpdate()->findOrFail($package->id);
                $oldPath = $current->photo_path;
                $current->fill($fields);
                if ($path !== null || $remove) {
                    $current->photo_path = $path;
                }
                $current->save();

                return $oldPath !== $current->photo_path ? $oldPath : null;
            }, 3));
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('catering.panel.packages.edit', $package)
                ->withErrors(['name' => 'Nama paket ini sudah ada di katalog menu.'])->withInput($request->only('name', 'contents', 'unit_price', 'meal_session'));
        }
        if ($oldPath !== null && ! CateringOrderPackageLine::query()->where('photo_path', $oldPath)->exists()) {
            CateringPackagePhotos::delete($oldPath);
        }

        return redirect()->route('catering.panel.packages')->with('menu_notice', 'Paket menu diperbarui. Pesanan yang sudah masuk tetap memakai data lama.');
    }

    public function photo(Request $request, CateringDailyPackage $package): StreamedResponse
    {
        if (Gate::denies('manage-catering-menu') && Gate::denies('viewKitchenRecap', CateringOrder::class)) {
            Gate::authorize('create', CateringOrder::class);
            $orderedByMandor = CateringOrderPackageLine::query()
                ->where('package_id', $package->id)
                ->whereHas('order', fn ($query) => $query->where('mandor_id', $request->user()->id))
                ->exists();
            $visibleInCatalog = $package->active && ! CateringCreditReview::isHeld($request->user());
            abort_unless($orderedByMandor || $visibleInCatalog, 404);
        }

        return CateringPackagePhotos::response($package->photo_path);
    }

    public function changeStatus(Request $request, CateringDailyPackage $package): RedirectResponse
    {
        Gate::authorize('manage-catering-menu');
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $package->update(['active' => (bool) $data['active']]);

        return redirect()->route('catering.panel.packages')->with('menu_notice', $package->active
            ? "Paket {$package->name} diaktifkan kembali dan tampil di menu Mandor."
            : "Paket {$package->name} dinonaktifkan (tidak tampil untuk pesanan baru; pesanan lama tetap aman).");
    }

    private function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'contents' => ['required', 'string', 'max:300'],
            'unit_price' => ['required', 'integer', 'min:1', 'max:'.CateringDailyPackage::MAX_UNIT_PRICE],
            'meal_session' => ['sometimes', 'string', Rule::in(array_keys(CateringDailyPackage::SESSION_OPTIONS))],
            'package_photo' => CateringPackagePhotos::RULES,
        ];
    }

    private function fieldMessages(): array
    {
        return [
            'name.*' => 'Isi nama paket, maksimal 100 karakter.',
            'contents.*' => 'Isi komposisi paket, maksimal 300 karakter.',
            'unit_price.*' => 'Isi harga per porsi dalam rupiah bulat antara 1 dan 1.000.000.',
            'meal_session.*' => 'Pilih sesi berlaku: Siang & Sore, Siang saja, atau Sore saja.',
            'package_photo.*' => 'Pilih foto JPG, PNG, atau WebP maksimal 2 MB dan 8192 × 8192 piksel.',
        ];
    }
}
