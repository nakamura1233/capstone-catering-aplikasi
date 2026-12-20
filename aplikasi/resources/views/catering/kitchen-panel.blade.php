<header class="kitchen-banner">
    <div>
        <p class="kitchen-kicker">PRODUKSI KATERING</p>
        <h1>Panel Dapur</h1>
        <p>Masuk sebagai <strong>{{ $account->name }}</strong>. Pilih sesi di bawah untuk melihat foto menu, jumlah porsi, dan mulai produksi.</p>
    </div>
    @include('catering.kitchen-mark')
</header>

<div class="kitchen-entry">
    <div>
        <h2>Persiapan per sesi</h2>
        <p>Lihat foto paket, total porsi, daftar pengemasan per pesanan, dan konfirmasi status masak.</p>
    </div>
    <a class="kitchen-button" href="{{ route('catering.panel.kitchen.recap') }}">Buka rekap Dapur <span aria-hidden="true">→</span></a>
</div>

@if (! empty($kitchenSlots))
    <section aria-labelledby="kitchen-schedule-title">
        <h2 id="kitchen-schedule-title">Jadwal produksi hari ini &amp; besok</h2>
        <div class="kitchen-schedule-grid">
            @foreach ($kitchenSlots as $slot)
                <a class="kitchen-schedule-card kitchen-schedule-card--{{ $slot['state'] }}" href="{{ route('catering.panel.kitchen.recap', ['service_date' => $slot['service_date'], 'meal_session' => $slot['meal_session']]) }}">
                    <span @class(['status-pill', 'status-pill--final' => in_array($slot['state'], ['ready', 'waiting'], true)])>{{ $slot['status'] }}</span>
                    <strong>{{ $slot['label'] }}</strong>
                    <span class="muted">{{ $slot['portions'] }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif

<section class="panel-block" aria-labelledby="kitchen-guide">
    <h2 id="kitchen-guide">Alur kerja Dapur</h2>
    <div class="kitchen-guide">
        <div>
            <span class="status-pill">1 · Perkiraan bahan</span>
            <p>Selama sesi terbuka, cek foto menu &amp; total porsi sementara untuk menyiapkan bahan baku.</p>
        </div>
        <div>
            <span class="status-pill status-pill--final">2 · Masak &amp; packing</span>
            <p>Setelah Admin menerbitkan Rekap Final, klik <strong>Mulai Masak</strong>, centang nomor pesanan saat dikemas, lalu klik <strong>Siap Antar</strong>.</p>
        </div>
    </div>
</section>

<form class="kitchen-exit" method="post" action="{{ route('logout') }}">
    @csrf
    <button class="secondary" type="submit">Keluar</button>
</form>
