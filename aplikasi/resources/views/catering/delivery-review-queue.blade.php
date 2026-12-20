@extends('catering.layout')

@section('title', 'Antrean pemeriksaan kiriman')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke panel</a></p>
    <h1>Antrean pemeriksaan kiriman</h1>
    <p>Hanya kiriman yang jumlah sampainya sudah dicatat Pengantar. Antrean diurutkan dari catatan paling lama. Status pemeriksaan bukan keputusan tagihan.</p>
    @if ($invalidStatus)
        <p class="notice" role="status">Filter tidak dikenali. Menampilkan antrean awal.</p>
    @endif
    <div class="recap-filters">
        <nav class="recap-filter-group" aria-label="Filter pemeriksaan">
            <p>Kategori pemeriksaan</p>
            @foreach ($filters as $value => $label)
                <a href="{{ route('catering.panel.delivery.reviews', ['status' => $value]) }}" @if ($status === $value) aria-current="true" @endif>
                    {{ $label }} ({{ $counts[$value] ?? 0 }})
                </a>
            @endforeach
        </nav>
    </div>

    <section class="panel-block" aria-labelledby="review-results">
        <h2 id="review-results">{{ $filters[$status] }}</h2>
        @if ($receipts->isEmpty())
            <div class="courier-empty">
                <p><strong>Tidak ada kiriman pada filter ini.</strong></p>
                <p class="muted">Kiriman baru masuk ke antrean ini setelah Pengantar mencatat pesanan sampai di lokasi tujuan. Untuk memberangkatkan pesanan baru atau menugaskan Pengantar, buka Pratinjau Rekap atau Daftar Pesanan.</p>
                <div class="actions">
                    <a class="destination-action" href="{{ route('catering.panel.recap') }}">Buka pratinjau rekap</a>
                    <a class="destination-action" href="{{ route('catering.panel') }}">Lihat daftar pesanan</a>
                </div>
            </div>
        @else
            <ul class="order-list">
                @foreach ($receipts as $receipt)
                    @php($dispatch = $receipt->dispatch)
                    @php($order = $dispatch->order)
                    <li>
                        <div>
                            <p><strong><a href="{{ route('catering.panel.orders.show', $order) }}#delivery-review">{{ $order->mandor->name }}</a></strong></p>
                            <p>{{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</p>
                        </div>
                        <div>
                            <p>Acuan: {{ $dispatch->reference_portions }} porsi · Dibawa: {{ $dispatch->carried_portions }} porsi</p>
                            <p><strong>Sampai: {{ $receipt->received_portions }} porsi</strong></p>
                            @if ($receipt->received_packages !== null)
                                @include('catering.dispatch-package-lines', ['dispatchPackages' => $dispatch->package_snapshot, 'arrivedPackages' => $receipt->received_packages])
                                @if ($status === 'supplement')
                                    <p>{{ $receipt->supplement->received_at === null ? 'Menunggu susulan' : 'Susulan sudah tercatat sampai' }}</p>
                                @elseif ($status === 'complete')
                                    <p>
                                        <span @class(['status-pill', 'status-pill--final' => $receipt->packageAcceptance !== null])>
                                            {{ $receipt->packageAcceptance !== null ? 'Bukti penerimaan sudah disahkan' : 'Menunggu pengesahan bukti penerimaan' }}
                                        </span>
                                    </p>
                                @endif
                            @elseif ($receipt->hasRecipientDiscrepancy())
                                <p><strong>Konfirmasi berbeda dari catatan Pengantar</strong></p>
                            @elseif ($receipt->recipientConfirmation)
                                <p>Konfirmasi penerima tercatat</p>
                            @else
                                <p>Konfirmasi penerima belum dicatat</p>
                            @endif
                            @if ($status === 'follow_up' && $receipt->clarification_exists)
                                <p>Klarifikasi tercatat</p>
                            @endif
                            <p class="muted">Dicatat {{ $receipt->recorded_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }})</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($receipts->hasPages())
            <nav class="pagination" aria-label="Halaman antrean">
                @if ($receipts->previousPageUrl())
                    <a href="{{ $receipts->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                @if ($receipts->nextPageUrl())
                    <a href="{{ $receipts->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
