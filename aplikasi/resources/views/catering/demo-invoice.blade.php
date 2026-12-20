@extends('catering.layout')

@section('title', 'Tagihan demo')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel.orders.show', $order) }}">Kembali ke detail pesanan</a> · <a href="{{ route('catering.panel.demo-invoices') }}">Lihat semua tagihan</a></p>
    <h1>Tagihan paket</h1>
    <p class="notice"><strong>DEMO — bukan tagihan resmi</strong>. Gunakan hanya data sintetis. Tidak ada pembayaran yang diproses.</p>
    <p>{{ $order->mandor->name }} · {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</p>
    @if (session('demo_notice'))
        <p class="notice" role="status">{{ session('demo_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if ($invoice || $quote)
        <section class="panel-block">
            <h2>{{ $invoice ? 'DEMO-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT) : 'Jumlah dari bukti penerimaan' }}</h2>
            <ul class="history">
                @foreach ($invoice?->lines ?? $quote['lines'] as $line)
                    <li>{{ $line['name'] }}: {{ $line['portions'] }} × Rp{{ number_format($line['unit_price'], 0, ',', '.') }} = Rp{{ number_format($line['subtotal'], 0, ',', '.') }}</li>
                @endforeach
            </ul>
            <p><strong>Total: Rp{{ number_format($invoice?->total ?? $quote['total'], 0, ',', '.') }}</strong></p>
            @if ($invoice)
                <span @class(['status-pill', 'status-pill--final' => $balance === 0])>{{ $balance === 0 ? 'Lunas' : 'Belum lunas' }}</span>
                <p>Terbit {{ $invoice->issued_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
                <p>Jatuh tempo: {{ $invoice->due_on?->format('d/m/Y') ?? 'belum tercatat' }}.</p>
                <p class="notice"><strong class="key-value">Sisa tagihan: Rp{{ number_format($balance, 0, ',', '.') }}</strong></p>
            @else
                <form method="post" action="{{ route('catering.panel.orders.demo-invoice.store', $order) }}">
                    @csrf
                    <label for="demo-due-on">Jatuh tempo (tanggal contoh)</label>
                    <input id="demo-due-on" name="due_on" type="date" min="{{ $order->service_date->toDateString() }}" value="{{ is_string(old('due_on')) ? old('due_on') : $defaultDueOn }}" required>
                    <button type="submit">Terbitkan tagihan demo</button>
                </form>
            @endif
        </section>
    @else
        <p>Tagihan belum bisa diterbitkan. Jumlah akhir dan <a href="{{ route('catering.panel.orders.package-acceptance', $order) }}">bukti penerimaan yang cocok</a> harus tersedia.</p>
    @endif

    @if ($cash)
        <section class="panel-block">
            <h2>Tunai dari Pengantar</h2>
            <p>Rp{{ number_format($cash->amount, 0, ',', '.') }}@if($admin) · {{ $cash->courier->name }}@endif · {{ $cash->collected_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
            @if ($cash->payment_id)
                <p><strong>Setoran dikonfirmasi</strong>. Nominal sudah masuk riwayat pembayaran.</p>
            @else
                <p><strong>Menunggu setoran Pengantar</strong>. Sisa tagihan belum berubah.</p>
                @if ($admin && $invoice)
                    <form method="post" action="{{ route('catering.panel.orders.demo-invoice.deposit', $order) }}">
                        @csrf
                        <button type="submit">Konfirmasi setoran diterima</button>
                    </form>
                @elseif ($admin)
                    <p>Terbitkan tagihan demo sebelum mengonfirmasi setoran.</p>
                @endif
            @endif
        </section>
    @endif

    @if ($invoice)
        @php($otherPaymentLimit = max(0, $balance - ($cash && $cash->payment_id === null ? $cash->amount : 0)))
        <section class="panel-block">
            <h2>Riwayat pembayaran demo</h2>
            <ul class="history">
                @forelse ($invoice->payments->sortBy('id') as $payment)
                    <li>{{ $payment->recorded_at->format('d/m/Y') }} · {{ ucfirst($payment->method) }} · Rp{{ number_format($payment->amount, 0, ',', '.') }}@if($admin) · {{ $payment->reference }}@endif</li>
                @empty
                    <li>Belum ada pembayaran.</li>
                @endforelse
            </ul>
            @if ($admin && $otherPaymentLimit > 0)
                <form method="post" action="{{ route('catering.panel.orders.demo-invoice.payment', $order) }}">
                    @csrf
                    <label for="demo-method">Metode pembayaran contoh</label>
                    <select name="method" id="demo-method">
                        <option value="transfer" @selected(old('method') === 'transfer')>Transfer</option>
                        <option value="tunai" @selected(old('method') === 'tunai')>Tunai</option>
                    </select>
                    <label for="demo-reference">Rujukan bukti sintetis</label>
                    <input id="demo-reference" name="reference" maxlength="80" value="{{ is_string(old('reference')) ? old('reference') : '' }}" required>
                    <label for="demo-amount">Jumlah dibayar (Rp)</label>
                    <input id="demo-amount" name="amount" type="number" inputmode="numeric" min="1" max="{{ $otherPaymentLimit }}" step="1" value="{{ is_scalar(old('amount')) ? old('amount') : $otherPaymentLimit }}" required>
                    <button type="submit">Catat pembayaran demo</button>
                </form>
            @endif
        </section>
        @if ($admin)
            <section class="panel-block">
                <h2>Simulasi plafon Mandor</h2>
                <p>Sisa semua tagihan demo Mandor ini: Rp{{ number_format($outstanding, 0, ',', '.') }}.</p>
                <p>Hanya simulasi. Tidak menyimpan plafon atau menahan pesanan.</p>
                <form method="get" action="{{ route('catering.panel.orders.demo-invoice', $order) }}">
                    <label for="demo-limit">Plafon contoh (Rp)</label>
                    <input id="demo-limit" name="plafon" type="number" inputmode="numeric" min="1" max="999999999999" step="1" value="{{ $limit }}" required>
                    <button type="submit">Bandingkan plafon</button>
                </form>
                @if ($limit !== null)
                    <p role="status">{{ $outstanding > $limit ? 'Saldo demo melewati plafon.' : ($outstanding === $limit ? 'Tepat pada batas, tidak melewati plafon.' : 'Saldo demo di bawah plafon.') }}</p>
                @endif
            </section>
        @endif
    @endif
@endsection
