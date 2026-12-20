<h3>Kiriman susulan</h3>
@if ($receipt->supplement)
    @php($supplement = $receipt->supplement)
    <p>Susulan {{ $supplement->portions }} porsi · Pengantar: {{ $supplement->courier->name }}.</p>
    @include('catering.recap-package-lines', ['lines' => $supplement->packages ?? []])
    @if ($supplement->received_at)
        <p>Dicatat sampai {{ $supplement->received_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
    @else
        <p>Sudah ditugaskan, belum tercatat sampai.</p>
    @endif
    <p>Total tercatat sampai: {{ $receipt->received_portions + ($supplement->received_at ? $supplement->portions : 0) }} dari {{ $dispatchRecord->reference_portions }} porsi.</p>
    <p>Catatan kiriman awal dan pemeriksaan tetap tersimpan. Ini bukan keputusan tagihan.</p>
@elseif ($couriers->isNotEmpty())
    @if ($receipt->received_packages !== null)
        <p>Paket yang masih kurang:</p>
        @include('catering.recap-package-lines', ['lines' => $dispatchRecord->shortfallPackages()])
        <p class="muted">Tugaskan susulan hanya jika seluruh sisa bisa dipenuhi. Penugasan belum bisa dibatalkan dari panel.</p>
    @endif
    <form method="post" action="{{ route('catering.panel.orders.supplement', $order) }}">
        @csrf
        <label for="supplement-courier">Pengantar susulan</label>
        <select id="supplement-courier" name="courier_id" required>
            <option value="">Pilih akun aktif</option>
            @foreach ($couriers as $courier)
                <option value="{{ $courier->id }}" @selected((string) old('courier_id', $dispatchRecord->courier_id) === (string) $courier->id)>{{ $courier->name }} · {{ $courier->email ?? $courier->phone ?? 'Tanpa kontak' }}</option>
            @endforeach
        </select>
        @php($remaining = $dispatchRecord->reference_portions - $receipt->received_portions)
        <button type="submit">{{ $receipt->received_packages !== null ? "Kirim $remaining porsi susulan" : "Tugaskan susulan $remaining porsi" }}</button>
    </form>
@else
    <p>Belum ada Pengantar aktif untuk susulan.</p>
@endif
