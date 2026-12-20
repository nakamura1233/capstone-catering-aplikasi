<?php

namespace App\Http\Controllers;

use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\CateringRecapUse;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class CateringRecapUseController extends Controller
{
    public function __invoke(Request $request, CateringRecapPublication $publication): RedirectResponse
    {
        Gate::authorize('recordRecapUse', CateringOrder::class);
        $recordedAt = now();
        $data = $request->validate([
            'used_at' => ['bail', 'required', 'string', 'date_format:Y-m-d\TH:i', function (string $attribute, string $value, Closure $fail) use ($publication, $recordedAt): void {
                $usedAt = Carbon::createFromFormat('!Y-m-d\TH:i', $value, config('app.timezone'));
                // Form hanya meminta ketelitian menit, termasuk menit penerbitan itu sendiri.
                if ($usedAt->lt($publication->published_at->copy()->startOfMinute()) || $usedAt->gt($recordedAt)) {
                    $fail('Waktu pemakaian harus antara waktu terbit dan waktu sekarang.');
                }
            }],
            'confirmation' => ['required', 'string', 'max:500'],
        ], [
            'used_at.*' => 'Isi tanggal dan waktu pemakaian yang valid.',
            'confirmation.*' => 'Isi dasar konfirmasi Dapur, maksimal 500 karakter.',
        ]);

        // Satu pemakaian pertama per terbitan. Klik ulang tidak boleh menimpa bukti awal.
        $use = CateringRecapUse::query()->createOrFirst(['publication_id' => $publication->id], [
            'recorded_by' => $request->user()->id,
            'used_at' => Carbon::createFromFormat('!Y-m-d\TH:i', $data['used_at'], config('app.timezone')),
            'recorded_at' => $recordedAt,
            'confirmation' => $data['confirmation'],
        ]);

        $redirect = redirect()->route('catering.panel.recap.publication', $publication);
        if (! $use->wasRecentlyCreated) {
            return $redirect->withErrors(['usage' => 'Pemakaian pertama untuk terbitan ini sudah dicatat.']);
        }

        return $redirect->with('recap_use_notice', 'Konfirmasi pemakaian pertama dicatat.');
    }
}
