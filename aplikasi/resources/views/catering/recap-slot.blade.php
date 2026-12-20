<article class="recap-slot">
    <h3>
        {{ ucfirst($selected['meal_session']) }} ·
        <span class="status-pill {{ $isClosed ? 'status-pill--final' : '' }}">{{ $isClosed ? 'Sesi sudah ditutup' : 'Sesi terbuka' }}</span>
        @if ($latestPublication?->kitchenProgress?->status === 'ready')
            <span class="status-pill status-pill--final">Dapur: Siap diantar</span>
        @elseif ($latestPublication?->kitchenProgress?->status === 'cooking')
            <span class="status-pill">Dapur: Sedang dimasak</span>
        @endif
    </h3>
    @if ($submittedCount > 0)
        <p><strong>{{ $submittedCount }} pengajuan belum final · {{ $submittedPortions }} porsi</strong></p>
        @can('finalizeSession', \App\Models\CateringOrder::class)
            <form method="post" action="{{ route('catering.panel.recap.finalize') }}" data-slot-mutation>
                @csrf
                <input type="hidden" name="service_date" value="{{ $selected['service_date'] }}">
                <input type="hidden" name="meal_session" value="{{ $selected['meal_session'] }}">
                <button type="submit" aria-label="Finalkan sesi {{ ucfirst($selected['meal_session']) }} tanggal {{ $selected['service_date'] }}">Finalkan sesi</button>
            </form>
            <p class="muted">Tindakan ini menutup sesi dan memfinalkan seluruh pengajuannya.</p>
        @endcan
    @endif

    @if ($orders->isEmpty())
        <p class="muted">Belum ada pesanan final untuk tanggal dan sesi ini.</p>
    @else
        <p class="notice"><strong>{{ $totalPortions }} porsi final</strong> · {{ $orders->count() }} pesanan</p>
        @include('catering.recap-package-totals', ['slotHeading' => true])
        <h4>Rincian per pesanan</h4>
        <ul class="order-list">
            @foreach ($orders as $order)
                <li>
                    <div>
                        <p><strong><a href="{{ route('catering.panel.orders.show', $order) }}">{{ $order->mandor->name }}</a></strong></p>
                        <p class="muted"><strong>{{ $order->portions }} porsi</strong> · versi {{ $order->final_version }}</p>
                    </div>
                    <div>
                        @if ($order->dispatched_at !== null)
                            <span class="status-pill status-pill--final">
                                {{ $order->dispatchRecord?->courier ? 'Diantar · '.$order->dispatchRecord->courier->name : 'Berangkat · belum pilih Pengantar' }}
                            </span>
                        @elseif ($latestPublication !== null && ! $order->hasDeliveryDestination())
                            <span class="status-pill">Tujuan belum lengkap</span>
                        @elseif ($latestPublication !== null && ! $needsRepublish)
                            <a class="destination-action" href="{{ route('catering.panel.orders.show', $order) }}#dispatch-title">Berangkatkan &amp; tugaskan →</a>
                        @elseif ($isClosed)
                            <span class="muted">Menunggu penerbitan</span>
                        @else
                            <span class="muted">Sesi masih terbuka</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($isClosed)
            <h4>Riwayat terbitan</h4>
            @if ($publications->isEmpty())
                <p>Belum ada rekap yang diterbitkan.</p>
            @else
                <ul class="order-list">
                    @foreach ($publications as $publication)
                        <li>
                            <p><a href="{{ route('catering.panel.recap.publication', $publication) }}">Terbitan {{ $publication->version }}</a></p>
                            <p>{{ $publication->total_portions }} porsi · {{ $publication->published_at->format('d/m/Y H:i') }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
            @can('publishRecap', \App\Models\CateringOrder::class)
                @if ($needsRepublish)
                    @if ($latestPublication !== null)
                        <p class="notice">Ada perubahan porsi/pesanan sejak Terbitan {{ $latestPublication->version }}. Terbitkan versi baru agar Dapur dan pengantaran memakai acuan terbaru.</p>
                    @endif
                    <form method="post" action="{{ route('catering.panel.recap.publish') }}" data-slot-mutation>
                        @csrf
                        <input type="hidden" name="service_date" value="{{ $selected['service_date'] }}">
                        <input type="hidden" name="meal_session" value="{{ $selected['meal_session'] }}">
                        <button type="submit" aria-label="Terbitkan rekap {{ ucfirst($selected['meal_session']) }} tanggal {{ $selected['service_date'] }}">Terbitkan rekap</button>
                    </form>
                    <p class="muted">Penerbitan belum berarti rekap sudah dipakai Dapur.</p>
                @elseif ($latestPublication !== null)
                    <p class="notice kitchen-notice-ok">
                        <strong>Terbitan {{ $latestPublication->version }} sudah terbaru.</strong>
                        Tidak ada perubahan pesanan sejak penerbitan terakhir. Klik <strong>Berangkatkan &amp; tugaskan</strong> pada pesanan di atas untuk mengirim ke Pengantar.
                    </p>
                @endif
            @endcan
        @endif
    @endif
</article>
