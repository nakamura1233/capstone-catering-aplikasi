<section class="panel-block" aria-labelledby="delivery-review">
    <h2 id="delivery-review">Pemeriksaan Admin</h2>
    <p><a href="{{ route('catering.panel.delivery.reviews') }}">Buka antrean pemeriksaan kiriman</a></p>
    @php($receipt = $dispatchRecord->receipt)
    @php($isPackageReceipt = $receipt->received_packages !== null)
    @php($matches = $dispatchRecord->quantitiesMatch())
    @if ($isPackageReceipt)
        @if ($matches)
            <p>Jumlah sampai cocok dengan acuan dan jumlah dibawa untuk setiap paket.</p>
        @else
            <ul>
                @foreach ($dispatchRecord->package_snapshot as $package)
                    @php($arrived = $receipt->received_packages[$package['package_id']])
                    @php($missingFromReference = $package['portions'] - $arrived)
                    @php($missingFromCarried = $package['carried_portions'] - $arrived)
                    @if ($missingFromReference > 0 || $missingFromCarried > 0)
                        <li>{{ $package['name'] }}: {{ $missingFromReference > 0 ? 'kurang '.$missingFromReference.' dari acuan' : 'sesuai acuan' }}, {{ $missingFromCarried > 0 ? 'kurang '.$missingFromCarried.' dari jumlah dibawa' : 'sesuai jumlah dibawa' }}.</li>
                    @endif
                @endforeach
            </ul>
        @endif
    @else
        @php($fromReference = $receipt->received_portions - $dispatchRecord->reference_portions)
        @php($fromCarried = $receipt->received_portions - $dispatchRecord->carried_portions)
        <ul>
            <li>{{ $fromReference === 0 ? 'Jumlah sampai sesuai acuan' : ($fromReference < 0 ? 'Kurang ' : 'Lebih ').abs($fromReference).' porsi dari acuan' }}.</li>
            <li>{{ $fromCarried === 0 ? 'Jumlah sampai sama dengan jumlah dibawa' : ($fromCarried < 0 ? 'Kurang ' : 'Lebih ').abs($fromCarried).' porsi dari jumlah dibawa' }}.</li>
        </ul>
    @endif
    @if ($receipt->discrepancy_note !== null)
        <p><strong>Catatan Pengantar:</strong> {{ $receipt->discrepancy_note }}</p>
    @endif
    <p>{{ $isPackageReceipt ? 'Pencatatan bukti penerimaan dilakukan terpisah dari pemeriksaan ini.' : 'Bandingkan catatan Pengantar dengan konfirmasi penerima jika tersedia.' }} Pemeriksaan ini belum menetapkan kelayakan tagihan.</p>
    @if ($isPackageReceipt && ! $receipt->review)
        <details @if ($errors->has('review') || $errors->has('notes')) open @endif>
            <summary>Pemeriksaan tambahan (opsional)</summary>
    @endif
    @if ($receipt->review)
        @if ($receipt->review->outcome === \App\Models\CateringDeliveryReview::CHECKED && $receipt->hasRecipientDiscrepancy())
            <p class="notice">Konfirmasi penerima berbeda. Kiriman masuk antrean tindak lanjut; pemeriksaan awal tetap tersimpan.</p>
        @endif
        <p>Pemeriksaan awal dicatat oleh <strong>{{ $receipt->review->reviewer->name }}</strong> pada {{ $receipt->review->reviewed_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
        @if ($receipt->review->notes !== '')
            <p>Catatan: {{ $receipt->review->notes }}</p>
        @endif
    @else
        @if ($receipt->hasRecipientDiscrepancy())
            <p class="notice">Pernyataan penerima berbeda dari catatan Pengantar. Catat sebagai perlu tindak lanjut.</p>
        @elseif (! $matches)
            <p class="notice">{{ $isPackageReceipt ? 'Ada selisih paket. Catatan pemeriksaan tidak diperlukan untuk membuat keputusan susulan.' : 'Jumlah acuan, dibawa, dan sampai tidak semuanya sama. Catat sebagai perlu tindak lanjut.' }}</p>
        @endif
        @if ($isPackageReceipt && $matches)
            <form method="post" action="{{ route('catering.panel.orders.delivery-review', $order) }}">
                @csrf
                <input type="hidden" name="outcome" value="checked">
                <button type="submit">Jumlah cocok, sudah diperiksa</button>
            </form>
            <details @if (old('outcome') === 'follow_up') open @endif>
                <summary>Ada masalah lain?</summary>
        @endif
        <form method="post" action="{{ route('catering.panel.orders.delivery-review', $order) }}">
            @csrf
            @if ($isPackageReceipt)
                <input type="hidden" name="outcome" value="follow_up">
            @else
                <label for="review-outcome">Hasil pemeriksaan</label>
                <select id="review-outcome" name="outcome" required>
                    <option value="">Pilih hasil</option>
                    @if ($matches && ! $receipt->hasRecipientDiscrepancy())
                        <option value="checked" @selected(old('outcome') === 'checked')>Jumlah cocok, sudah diperiksa</option>
                    @endif
                    <option value="follow_up" @selected(old('outcome') === 'follow_up')>Perlu tindak lanjut</option>
                </select>
            @endif
            <label for="review-notes">Catatan pemeriksaan</label>
            <textarea id="review-notes" name="notes" rows="3" maxlength="500" required>{{ is_string(old('notes')) ? old('notes') : '' }}</textarea>
            <button type="submit">{{ $isPackageReceipt ? 'Catat perlu tindak lanjut' : 'Catat pemeriksaan' }}</button>
        </form>
        @if ($isPackageReceipt && $matches)
            </details>
        @endif
    @endif
    @if ($isPackageReceipt && ! $receipt->review)
        </details>
    @endif
    @if ($receipt->needsFollowUp())
        <h3>Hasil klarifikasi</h3>
        @if ($receipt->clarification)
            <p>{{ $receipt->clarification->notes }}</p>
            <p class="muted">Dicatat oleh {{ $receipt->clarification->recorder->name }} pada {{ $receipt->clarification->recorded_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
        @else
            <form method="post" action="{{ route('catering.panel.orders.delivery-clarification', $order) }}">
                @csrf
                <label for="clarification-note">Apa yang diketahui setelah dicek?</label>
                <textarea id="clarification-note" name="clarification_note" rows="3" maxlength="500" aria-describedby="clarification-help" required>{{ is_string(old('clarification_note')) ? old('clarification_note') : '' }}</textarea>
                <p id="clarification-help" class="muted">Tulis temuan dan sumbernya. Catatan pertama tidak bisa ditimpa. Menyimpan catatan tidak menutup tindak lanjut.</p>
                <button type="submit">Simpan hasil klarifikasi</button>
            </form>
        @endif
    @endif
    @if ($receipt->supplement || $canDecideShortfall)
        @include('catering.delivery-supplement')
    @endif
    @if ($receipt->shortfallClosure || $canDecideShortfall)
        @include('catering.delivery-shortfall-closure')
    @endif
</section>
