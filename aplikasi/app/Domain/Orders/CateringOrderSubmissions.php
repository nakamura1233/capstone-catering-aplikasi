<?php

namespace App\Domain\Orders;

use App\Models\CateringDailyPackage;
use App\Models\CateringOrder;
use App\Models\CateringOrderAddition;
use App\Models\CateringOrderPackageLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

final class CateringOrderSubmissions
{
    public const ADDITION_CUTOFF_HOURS = [
        'siang' => '09:00',
        'sore' => '14:00',
    ];

    public function __construct(private CateringMealSessions $sessions) {}

    public static function hasAdditionCutoff(string $mealSession): bool
    {
        return isset(self::ADDITION_CUTOFF_HOURS[$mealSession]);
    }

    public static function additionCutoff(string $serviceDate, string $mealSession): CarbonImmutable
    {
        $hour = self::ADDITION_CUTOFF_HOURS[$mealSession] ?? throw new DomainException('Sesi makan tidak dikenali.');

        return CarbonImmutable::parse($serviceDate.' '.$hour.':00', 'Asia/Jakarta');
    }

    public static function additionCutoffLabel(string $mealSession): string
    {
        $hour = self::ADDITION_CUTOFF_HOURS[$mealSession] ?? null;

        return $hour === null ? 'sesi tidak aktif' : str_replace(':', '.', $hour).' WIB';
    }

    public static function isBeforeAdditionCutoff(string $serviceDate, string $mealSession, ?CarbonInterface $at = null): bool
    {
        if (! self::hasAdditionCutoff($mealSession)) {
            return false;
        }

        return ($at ?? now('Asia/Jakarta'))->lt(self::additionCutoff($serviceDate, $mealSession));
    }

    /** @return Builder<CateringOrder> */
    public function visibleTo(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('viewAny', CateringOrder::class);
        $orders = CateringOrder::query();

        if ($actor->catering_role === 'mandor') {
            // Batasi sejak query, baik pengguna membuka Blade maupun memakai API.
            $orders->where('mandor_id', $actor->id);
        }

        return $orders->latest('service_date')->latest('id');
    }

    public function submit(User $mandor, string $serviceDate, string $mealSession, int $portions, array $destination = []): CateringOrder
    {
        Gate::forUser($mandor)->authorize('create', CateringOrder::class);
        $this->ensureNotPastDate($serviceDate);
        $this->ensureBeforeCutoff($serviceDate, $mealSession);

        return $this->sessions->whileOpen($serviceDate, $mealSession, function () use ($mandor, $serviceDate, $mealSession, $portions, $destination): CateringOrder {
            $this->ensureBeforeCutoff($serviceDate, $mealSession);
            if (CateringDailyPackage::query()->availableForOrdering($mealSession)->exists()) {
                throw new DomainException('Sesi ini memakai katalog paket. Gunakan formulir Pesan paket.');
            }

            return $this->createOrder($mandor, $serviceDate, $mealSession, $portions, $destination);
        });
    }

    /** @param list<array{package_id: int, fingerprint: string, portions: int}> $items */
    public function submitPackages(User $mandor, string $serviceDate, string $mealSession, array $items, array $destination = []): CateringOrder
    {
        Gate::forUser($mandor)->authorize('create', CateringOrder::class);
        $this->ensureNotPastDate($serviceDate);
        $this->ensureBeforeCutoff($serviceDate, $mealSession);
        [$itemsById, $portions] = $this->normalizeItems($items);

        return $this->sessions->whileOpen($serviceDate, $mealSession, function () use ($mandor, $serviceDate, $mealSession, $itemsById, $portions, $destination): CateringOrder {
            $this->ensureBeforeCutoff($serviceDate, $mealSession);
            $lines = $this->buildValidatedLines($mealSession, $itemsById);
            $order = $this->createOrder($mandor, $serviceDate, $mealSession, $portions, $destination);
            $order->packageLines()->createMany($lines);

            return $order;
        });
    }

    /** @param list<array{package_id: int, fingerprint: string, portions: int}> $items */
    public function addPackages(User $mandor, string $serviceDate, string $mealSession, int $expectedPortions, array $items): CateringOrder
    {
        Gate::forUser($mandor)->authorize('create', CateringOrder::class);
        $this->ensureNotPastDate($serviceDate);
        $this->ensureBeforeCutoff($serviceDate, $mealSession, isAddition: true);
        if ($expectedPortions < 1) {
            throw new DomainException('Pesanan awal tidak valid; muat ulang halaman sebelum menambah paket.');
        }
        [$itemsById, $addedPortions] = $this->normalizeItems($items);

        return $this->sessions->whileOpen($serviceDate, $mealSession, function () use ($mandor, $serviceDate, $mealSession, $expectedPortions, $itemsById, $addedPortions): CateringOrder {
            CateringCreditReview::ensureCanOrder($mandor);
            $this->ensureBeforeCutoff($serviceDate, $mealSession, isAddition: true);

            $order = CateringOrder::query()
                ->where('mandor_id', $mandor->id)
                ->where('service_date', $serviceDate)
                ->where('meal_session', $mealSession)
                ->lockForUpdate()
                ->first();
            if ($order === null) {
                throw new DomainException('Pesanan untuk tanggal dan sesi ini belum tercatat.');
            }
            if ($order->status !== CateringOrder::SUBMITTED || $order->finalized_at !== null || $order->dispatched_at !== null) {
                throw new DomainException('Pesanan yang sudah difinalkan atau berangkat tidak dapat ditambah dari halaman menu.');
            }
            if ($order->portions !== $expectedPortions) {
                throw new DomainException('Pesanan sudah berubah sejak halaman dibuka; muat ulang sebelum menambah paket.');
            }
            if ($order->portions > CateringOrder::MAX_PORTIONS - $addedPortions) {
                throw new DomainException('Total porsi melebihi batas maksimum.');
            }

            /** @var Collection<int, CateringOrderPackageLine> $existingLines */
            $existingLines = $order->packageLines()->lockForUpdate()->get()->keyBy('package_id');
            if ($existingLines->isEmpty()) {
                throw new DomainException('Pesanan tanpa rincian paket tidak dapat ditambah lewat katalog paket.');
            }

            $incomingLines = $this->buildValidatedLines($mealSession, $itemsById);
            $newLines = [];
            foreach ($incomingLines as $incoming) {
                $existing = $existingLines->get($incoming['package_id']);
                if ($existing !== null) {
                    if (
                        $existing->name !== $incoming['name']
                        || $existing->contents !== $incoming['contents']
                        || $existing->unit_price !== $incoming['unit_price']
                        || $existing->photo_path !== $incoming['photo_path']
                    ) {
                        throw new DomainException('Isi atau harga paket '.$incoming['name'].' sudah berubah sejak pesanan awal sehingga tidak dapat digabung ke baris yang sama.');
                    }
                    $existing->portions += $incoming['portions'];
                    $existing->save();
                } else {
                    $newLines[] = $incoming;
                }
            }

            if ($newLines !== []) {
                $order->packageLines()->createMany($newLines);
            }

            $order->portions += $addedPortions;
            $order->save();

            // Versi 0 menandai pesanan pra-final, bukan keputusan atau terbitan Admin.
            $order->additions()->save((new CateringOrderAddition)->forceFill([
                'requested_by' => $mandor->id,
                'base_portions' => $expectedPortions,
                'additional_portions' => $addedPortions,
                'result_portions' => $order->portions,
                'base_version' => 0,
                'request_reason' => 'Tambahan langsung melalui katalog paket.',
                'status' => CateringOrderAddition::APPLIED,
            ]));

            return $order->refresh();
        });
    }

    /**
     * @param  list<array{package_id: int, fingerprint: string, portions: int}>  $items
     * @return array{0: array<int, array{package_id: int, fingerprint: string, portions: int}>, 1: int}
     */
    private function normalizeItems(array $items): array
    {
        $itemsById = array_column($items, null, 'package_id');
        $portions = array_sum(array_column($items, 'portions'));
        if ($items === [] || count($itemsById) !== count($items) || $portions < 1 || $portions > CateringOrder::MAX_PORTIONS) {
            throw new DomainException('Pilih paket yang berbeda dan isi jumlah porsi yang valid.');
        }

        return [$itemsById, (int) $portions];
    }

    /**
     * @param  array<int, array{package_id: int, fingerprint: string, portions: int}>  $itemsById
     * @return list<array{package_id: int, name: string, contents: string, unit_price: int, photo_path: ?string, portions: int}>
     */
    private function buildValidatedLines(string $mealSession, array $itemsById): array
    {
        // Kunci pilihan hingga pesanan dan salinan isi/harga tersimpan bersama.
        $packages = CateringDailyPackage::query()
            ->availableForOrdering($mealSession)
            ->whereKey(array_keys($itemsById))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($packages->count() !== count($itemsById)) {
            throw new DomainException('Paket pilihan tidak tersedia pada sesi ini; tinjau kembali.');
        }

        $lines = [];
        foreach ($packages as $package) {
            $item = $itemsById[$package->id];
            if ($item['portions'] < 1 || ! hash_equals($package->fingerprint(), $item['fingerprint'])) {
                throw new DomainException('Paket pilihan sudah berubah; tinjau kembali isi dan harganya.');
            }
            $lines[] = [
                'package_id' => $package->id,
                'name' => $package->name,
                'contents' => $package->contents,
                'unit_price' => $package->unit_price,
                'photo_path' => $package->photo_path,
                'portions' => $item['portions'],
            ];
        }

        return $lines;
    }

    private function ensureNotPastDate(string $serviceDate): void
    {
        if ($serviceDate < now('Asia/Jakarta')->toDateString()) {
            throw new DomainException('Pesanan baru tidak dapat dibuat untuk tanggal yang sudah lewat.');
        }
    }

    private function ensureBeforeCutoff(string $serviceDate, string $mealSession, bool $isAddition = false): void
    {
        if (! self::hasAdditionCutoff($mealSession)) {
            throw new DomainException('Sesi makan tidak dikenali.');
        }

        if (! self::isBeforeAdditionCutoff($serviceDate, $mealSession)) {
            $label = self::additionCutoffLabel($mealSession);
            throw new DomainException($isAddition
                ? "Batas tambahan sudah lewat ({$label})."
                : 'Batas pemesanan sesi '.ucfirst($mealSession)." sudah lewat ({$label}).");
        }
    }

    private function createOrder(User $mandor, string $serviceDate, string $mealSession, int $portions, array $destination): CateringOrder
    {
        CateringCreditReview::ensureCanOrder($mandor);
        // Pemilik berasal dari sesi login; pengiriman ulang tidak menimpa pengajuan.
        $order = CateringOrder::query()->createOrFirst([
            'mandor_id' => $mandor->id,
            'service_date' => $serviceDate,
            'meal_session' => $mealSession,
        ], [
            'portions' => $portions,
            'status' => CateringOrder::SUBMITTED,
        ] + $destination);

        if (! $order->wasRecentlyCreated) {
            throw new DomainException('Pesanan untuk tanggal dan sesi ini sudah tercatat.');
        }

        return $order;
    }
}
