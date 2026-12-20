@if ($receipt->shortfallClosure)
    @php($closure = $receipt->shortfallClosure)
    <h3>Sisa ditutup tanpa susulan</h3>
    <p>Acuan {{ $dispatchRecord->reference_portions }} porsi · Sampai {{ $receipt->received_portions }} porsi · Tidak disusulkan {{ $closure->portions }} porsi.</p>
    @include('catering.recap-package-lines', ['lines' => $closure->packages ?? []])
    <p>Alasan: {{ $closure->reason }}</p>
    <p class="muted">Ditutup oleh {{ $closure->closer->name }} pada {{ $closure->closed_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
    @if ($receipt->hasRecipientDiscrepancy())
        <p class="notice">Konfirmasi penerima berbeda. Tinjau kembali; riwayat penutupan tetap tersimpan.</p>
    @endif
@elseif ($receipt->received_packages !== null)
    <form method="post" action="{{ route('catering.panel.orders.close-shortfall', $order) }}">
        @csrf
        <p class="muted">Pilih ini jika sisa tidak bisa dikirim. Pesanan awal tetap {{ $dispatchRecord->reference_portions }} porsi; yang tercatat sampai tetap {{ $receipt->received_portions }} porsi. Sisa tidak bisa ditugaskan lagi dari panel.</p>
        <button type="submit" class="secondary">Tidak disusulkan</button>
    </form>
@else
    <details @if ($errors->has('closure_reason') || $errors->has('shortfall')) open @endif>
        <summary>Susulan tidak bisa dipenuhi?</summary>
        <form method="post" action="{{ route('catering.panel.orders.close-shortfall', $order) }}">
            @csrf
            <label for="closure-reason">Alasan tidak disusulkan</label>
            <textarea id="closure-reason" name="closure_reason" rows="2" maxlength="500" required>{{ is_string(old('closure_reason')) ? old('closure_reason') : '' }}</textarea>
            <p class="muted">Sisa tidak bisa ditugaskan lagi dari panel. Pesanan dan jumlah sampai tetap sama; tidak ada tagihan yang terbit.</p>
            <button type="submit">Tutup sisa {{ $dispatchRecord->reference_portions - $receipt->received_portions }} porsi</button>
        </form>
    </details>
@endif
