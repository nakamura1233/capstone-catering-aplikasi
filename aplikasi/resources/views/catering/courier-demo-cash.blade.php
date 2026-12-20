@if ($cash)
    <p><strong>{{ $cash->payment_id ? 'Setoran dikonfirmasi Admin' : 'Tunai diterima · menunggu setoran' }}</strong>: Rp{{ number_format($cash->amount, 0, ',', '.') }} (demo).</p>
@else
    <details>
        <summary>Catat tunai diterima (demo)</summary>
        <p>Isi hanya jika uang sudah diterima. Jika Mandor belum bayar, lewati bagian ini.</p>
        <form method="post" action="{{ route('catering.panel.delivery.demo-cash', $delivery) }}">
            @csrf
            <label for="cash-{{ $delivery->id }}">Uang tunai diterima (Rp)</label>
            <input id="cash-{{ $delivery->id }}" name="amount" type="number" inputmode="numeric" min="1" max="999999999999" step="1" required>
            <button type="submit">Simpan catatan tunai</button>
        </form>
    </details>
@endif
