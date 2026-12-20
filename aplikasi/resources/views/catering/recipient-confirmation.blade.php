<section class="panel-block" aria-labelledby="recipient-confirmation">
    <h2 id="recipient-confirmation">Konfirmasi penerima</h2>
    @php($receipt = $dispatchRecord->receipt)
    @if ($receipt->recipientConfirmation)
        @php($confirmation = $receipt->recipientConfirmation)
        <p>Penerima: <strong>{{ $confirmation->recipient_label }}</strong>.</p>
        <p>Menurut penerima: {{ $confirmation->confirmed_portions }} porsi.</p>
        <p>Dasar konfirmasi: {{ $confirmation->source_note }}</p>
        <p>Dicatat oleh {{ $confirmation->recorder->name }} pada {{ $confirmation->recorded_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
        @if ($receipt->hasRecipientDiscrepancy())
            <p class="notice"><strong>Berbeda dari catatan Pengantar.</strong> Selisih perlu diklarifikasi; catatan sebelumnya tidak diubah.</p>
        @endif
    @else
        <p>Konfirmasi penerima belum dicatat.</p>
        <p id="recipient-help">Isi hanya setelah penerima mengonfirmasi. Gunakan nama atau sebutan secukupnya; jangan cantumkan nomor pribadi. Catatan pertama tidak bisa ditimpa dari panel.</p>
        <form method="post" action="{{ route('catering.panel.orders.recipient-confirmation', $order) }}" aria-describedby="recipient-help">
            @csrf
            <label for="recipient-label">Nama atau sebutan penerima</label>
            <input id="recipient-label" name="recipient_label" maxlength="120" value="{{ is_string(old('recipient_label')) ? old('recipient_label') : '' }}" required>
            <label for="confirmed-portions">Jumlah menurut penerima</label>
            <input id="confirmed-portions" name="confirmed_portions" type="number" min="0" max="{{ \App\Models\CateringOrder::MAX_PORTIONS }}" step="1" inputmode="numeric" value="{{ is_scalar(old('confirmed_portions')) ? old('confirmed_portions') : '' }}" required>
            <label for="source-note">Dasar konfirmasi</label>
            <textarea id="source-note" name="source_note" rows="3" maxlength="500" required>{{ is_string(old('source_note')) ? old('source_note') : '' }}</textarea>
            <button type="submit">Catat konfirmasi penerima</button>
        </form>
    @endif
</section>
