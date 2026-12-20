<header class="courier-banner">
    <div class="courier-banner-main">
        <div>
            <p class="courier-kicker">PENGANTARAN LAPANGAN</p>
            <h1>Panel {{ $staffRole }}</h1>
            <p>Masuk sebagai <strong>{{ $account->name }}</strong>. Lihat kiriman yang ditugaskan kepadamu, buka titik peta, lalu catat paket sampai beserta foto bukti.</p>
        </div>
        <svg class="courier-mark" viewBox="0 0 96 76" aria-hidden="true">
            <rect x="8" y="16" width="46" height="34" rx="7" fill="#fff4d6" stroke="#8a4b08" stroke-width="2.5"/>
            <path d="M54 27h16l12 12v11H54z" fill="#f8d66d" stroke="#8a4b08" stroke-width="2.5" stroke-linejoin="round"/>
            <path d="M59 32h9l7 7H59z" fill="#fffdf6"/>
            <circle cx="26" cy="54" r="9" fill="#3a2c14" stroke="#fff4d6" stroke-width="2.5"/>
            <circle cx="70" cy="54" r="9" fill="#3a2c14" stroke="#fff4d6" stroke-width="2.5"/>
            <path d="M18 28h24M18 36h16" stroke="#9b5c14" stroke-width="2.5" stroke-linecap="round"/>
        </svg>
    </div>
    <div class="courier-banner-actions">
        <a class="destination-action" href="{{ route('catering.panel') }}">Muat ulang daftar kiriman</a>
        <form method="post" action="{{ route('logout') }}" style="margin:0;">
            @csrf
            <button class="secondary" style="margin:0;" type="submit">Keluar</button>
        </form>
    </div>
</header>

@if (! empty($courierSummary))
    <div class="courier-stats" aria-label="Ringkasan tugas Pengantar">
        <div class="courier-stat courier-stat--pending">
            <span class="courier-stat-num">{{ $courierSummary['pending'] }}</span>
            <span class="courier-stat-label">Perlu diantar</span>
        </div>
        <div class="courier-stat courier-stat--supplement">
            <span class="courier-stat-num">{{ $courierSummary['supplements'] }}</span>
            <span class="courier-stat-label">Susulan aktif</span>
        </div>
        <div class="courier-stat courier-stat--done">
            <span class="courier-stat-num">{{ $courierSummary['completed'] }}</span>
            <span class="courier-stat-label">Selesai dicatat</span>
        </div>
    </div>
@endif

@if ($supplements->isNotEmpty() || $supplements->hasPages())
    @include('catering.courier-supplements')
@endif

@include('catering.courier-deliveries')

<section class="panel-block" aria-labelledby="courier-guide">
    <h2 id="courier-guide">Alur kerja Pengantar di lapangan</h2>
    <div class="kitchen-guide">
        <div>
            <span class="status-pill">1 · Cek peta &amp; kontak</span>
            <p>Buka tombol <strong>Buka peta</strong> untuk arah lokasi proyek dan <strong>Telepon penerima</strong> bila titik pos berpindah.</p>
        </div>
        <div>
            <span class="status-pill">2 · Cocokkan jumlah</span>
            <p>Hitung paket bersama penerima di pos. Jika jumlah sampai berbeda dari yang dibawa, isi catatan selisih secara jujur.</p>
        </div>
        <div>
            <span class="status-pill status-pill--final">3 · Foto &amp; selesaikan</span>
            <p>Unggah foto serah terima di lokasi tujuan lalu tekan <strong>Catat paket sampai</strong>. Jika dititipi uang tunai, catat di formulir tunai.</p>
        </div>
    </div>
</section>
