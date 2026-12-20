@extends('catering.layout')

@section('title', 'Pantau operasional')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke panel Direktur</a></p>
    <h1>Pantau operasional</h1>
    <p>Lihat status pesanan dan pengantaran per tanggal dan sesi. Jumlah sampai berasal dari catatan Pengantar, bukan pengesahan penerimaan.</p>
    @if ($filterErrors->any())
        <ul class="errors" role="alert">
            @foreach ($filterErrors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <form method="get" action="{{ route('catering.panel.oversight') }}">
        <div class="fields">
            <div>
                <label for="service-date">Tanggal layanan</label>
                <input id="service-date" name="service_date" type="date" value="{{ is_string($filters['service_date'] ?? null) ? $filters['service_date'] : '' }}" required>
            </div>
            <div>
                <label for="meal-session">Sesi makan</label>
                <select id="meal-session" name="meal_session" required>
                    <option value="">Pilih sesi</option>
                    @foreach ($mealSessions as $mealSession)
                        <option value="{{ $mealSession }}" @selected(($filters['meal_session'] ?? null) === $mealSession)>{{ ucfirst($mealSession) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <button type="submit">Tampilkan pemantauan</button>
    </form>

    @if ($orders !== null)
        <section class="panel-block" aria-labelledby="oversight-results">
            <h2 id="oversight-results">Ringkasan sesi</h2>
            <p class="notice"><strong>{{ $orders->total() }} pesanan · {{ $finalCount }} final</strong> · {{ $recapVersion !== null ? 'Rekap terbitan '.$recapVersion : 'Rekap belum terbit' }}</p>
            @if ($orders->total() === 0)
                <p>Belum ada pesanan untuk tanggal dan sesi ini.</p>
            @else
                <ul class="order-list">
                    @foreach ($orders as $order)
                        @php($dispatch = $order->dispatchRecord)
                        @php($receipt = $dispatch?->receipt)
                        <li>
                            <div>
                                <p><strong>{{ $order->mandor->name }}</strong></p>
                                <p>{{ $dispatch?->progressLabel(includeRecipientDiscrepancy: true) ?? ($order->status === \App\Models\CateringOrder::FINALIZED ? 'Belum berangkat' : 'Menunggu finalisasi') }}</p>
                            </div>
                            <div>
                                <p>{{ $order->portions }} porsi {{ $order->status === \App\Models\CateringOrder::FINALIZED ? 'final' : 'diajukan' }}@if ($dispatch) · {{ $dispatch->carried_portions }} dibawa @endif</p>
                                @if ($receipt)
                                    <p>{{ $receipt->received_portions }} sampai pada kiriman awal</p>
                                    @if ($receipt->supplement)
                                        <p>Susulan {{ $receipt->supplement->portions }} porsi · {{ $receipt->supplement->received_at === null ? 'belum tercatat sampai' : 'sudah tercatat sampai' }}</p>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($orders->hasPages())
                    <nav class="pagination" aria-label="Halaman pesanan">
                        @if ($orders->previousPageUrl())
                            <a href="{{ $orders->previousPageUrl() }}">Sebelumnya</a>
                        @endif
                        @if ($orders->nextPageUrl())
                            <a href="{{ $orders->nextPageUrl() }}">Berikutnya</a>
                        @endif
                    </nav>
                @endif
            @endif
        </section>
    @endif
@endsection
