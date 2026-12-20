<?php

namespace App\Domain\Orders;

use App\Models\CateringOrder;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CateringMealSessions
{
    public function isClosed(string $serviceDate, string $mealSession): bool
    {
        return DB::table('catering_meal_sessions')->where($this->key($serviceDate, $mealSession))->whereNotNull('closed_at')->exists();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public function whileOpen(string $serviceDate, string $mealSession, Closure $action): mixed
    {
        $key = $this->key($serviceDate, $mealSession);

        return DB::transaction(function () use ($key, $action) {
            // Pengajuan dan penutupan selalu mengunci baris sesi yang sama lebih dulu.
            // Upsert juga menangani sesi yang belum punya baris, tanpa celah cek-lalu-buat.
            DB::table('catering_meal_sessions')->upsert([$key], ['service_date', 'meal_session'], ['meal_session']);

            $session = DB::table('catering_meal_sessions')->where($key)->lockForUpdate()->first();
            if ($session->closed_at !== null) {
                throw new DomainException('Sesi sudah ditutup.');
            }

            return $action();
        }, 3);
    }

    public function finalize(User $admin, string $serviceDate, string $mealSession, CateringOrderWorkflow $workflow): int
    {
        Gate::forUser($admin)->authorize('finalizeSession', CateringOrder::class);
        $key = $this->key($serviceDate, $mealSession);

        return $this->whileOpen($serviceDate, $mealSession, function () use ($key, $admin, $workflow): int {
            $orders = CateringOrder::query()->where($key)->where('status', CateringOrder::SUBMITTED)
                ->orderBy('id')->lockForUpdate()->pluck('id');
            if ($orders->isEmpty()) {
                throw new DomainException('Tidak ada pengajuan untuk difinalkan pada sesi ini.');
            }

            foreach ($orders as $orderId) {
                $workflow->finalize($orderId);
            }

            // Penutupan dan versi pertama semua pesanan berhasil atau batal bersama.
            DB::table('catering_meal_sessions')->where($key)->update(['closed_by' => $admin->id, 'closed_at' => now()]);

            return $orders->count();
        });
    }

    /** @return array{service_date: string, meal_session: string} */
    private function key(string $serviceDate, string $mealSession): array
    {
        return ['service_date' => $serviceDate, 'meal_session' => $mealSession];
    }
}
