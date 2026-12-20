@extends('catering.layout')

@section('title', 'Tinjauan tunggakan')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke panel Admin</a> · <a href="{{ route('catering.panel.demo-invoices') }}">Daftar tagihan &amp; piutang</a></p>
    <h1>Tinjauan tunggakan Mandor</h1>
    <p class="notice">Demo. Penanda mengikuti umur tagihan yang belum lunas. Hanya Admin yang bisa menahan atau membuka izin pesan; akun Mandor tetap aktif.</p>
    @if (session('credit_notice'))
        <p class="notice" role="status">{{ session('credit_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section class="panel-block">
        <h2>Kebijakan waktu</h2>
        <form method="post" action="{{ route('catering.panel.credit-review.policy') }}">
            @csrf
            <label for="review-months">Tinjau setelah berapa bulan dari jatuh tempo?</label>
            <input id="review-months" name="months" type="number" inputmode="numeric" min="1" max="12" step="1" value="{{ $months }}" required>
            <button type="submit">Simpan batas tinjauan</button>
        </form>
        <p class="muted">Pembayaran sebagian tidak mengulang umur tagihan. Mengubah batas tidak otomatis menahan atau membuka izin. Tagihan lama tanpa tanggal jatuh tempo tidak menjadi pemicu.</p>
    </section>

    <section class="panel-block">
        <h2>Daftar Mandor aktif</h2>
        <ul class="history">
            @forelse ($mandors as $mandor)
                @php($invoices = $eligible->get($mandor->id, collect()))
                @php($debt = $runningDebt[$mandor->id] ?? null)
                @php($last = $lastEvents->get($mandor->id))
                <li>
                    <h3>{{ $mandor->name }}</h3>
                    @if ($mandor->catering_order_held)
                        <p><strong>Izin pesan ditahan</strong></p>
                    @else
                        <p>Izin pesan aktif.</p>
                    @endif
                    @if ($debt !== null)
                        <p>
                            Total sisa tagihan berjalan: <strong>Rp{{ number_format($debt['amount'], 0, ',', '.') }}</strong> ({{ $debt['count'] }} tagihan belum lunas)
                            · <a href="{{ route('catering.panel.demo-invoices', ['mandor' => $mandor->id, 'status' => 'belum-lunas']) }}">Lihat semua tagihan</a>
                        </p>
                    @endif
                    @if ($invoices->isNotEmpty())
                        <p><strong>Perlu tinjauan</strong>: {{ $invoices->count() }} tagihan bersisa melewati batas {{ $months }} bulan dari jatuh tempo.</p>
                        <ul>
                            @foreach ($invoices as $invoice)
                                <li><a href="{{ route('catering.panel.orders.demo-invoice', $invoice->order_id) }}">Tagihan demo #{{ $invoice->id }}</a> · jatuh tempo {{ $invoice->due_on->format('d/m/Y') }} · sisa Rp{{ number_format(max(0, $invoice->total - (int) $invoice->payments_sum_amount), 0, ',', '.') }}.</li>
                            @endforeach
                        </ul>
                    @elseif ($debt !== null)
                        <p class="muted">Belum melewati batas {{ $months }} bulan dari jatuh tempo — belum memenuhi syarat penahanan izin pesan.</p>
                    @endif
                    @if ($last)
                        <p class="muted">Keputusan terakhir: {{ $last->reason }} · {{ $last->name }} · {{ \Illuminate\Support\Carbon::parse($last->recorded_at)->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
                    @endif
                    @if ($mandor->catering_order_held || $invoices->isNotEmpty())
                        <form method="post" action="{{ route('catering.panel.credit-review.change', $mandor) }}">
                            @csrf
                            <input type="hidden" name="action" value="{{ $mandor->catering_order_held ? 'release' : 'hold' }}">
                            <label for="credit-reason-{{ $mandor->id }}">Alasan keputusan untuk {{ $mandor->name }}</label>
                            <textarea id="credit-reason-{{ $mandor->id }}" name="reason" rows="2" maxlength="300" required></textarea>
                            <button type="submit">{{ $mandor->catering_order_held ? 'Aktifkan kembali pemesanan' : 'Tahan pemesanan' }}</button>
                        </form>
                    @endif
                </li>
            @empty
                <li>Belum ada Mandor aktif.</li>
            @endforelse
        </ul>
        @if ($mandors->hasPages())
            <nav class="pagination" aria-label="Halaman Mandor">
                @if ($mandors->previousPageUrl())
                    <a href="{{ $mandors->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                @if ($mandors->nextPageUrl())
                    <a href="{{ $mandors->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
