@extends('catering.layout')

@section('title', 'Rekap Dapur')
@section('main-class', 'wide')

@section('content')
    <p class="no-print"><a href="{{ route('catering.panel') }}">Kembali ke panel Dapur</a></p>
    <header class="kitchen-banner">
        <div>
            <p class="kitchen-kicker">PERSIAPAN PRODUKSI</p>
            <h1>Rekap Dapur</h1>
            <p>Lihat foto &amp; komposisi paket, konfirmasi mulai masak, centang pesanan saat dikemas, lalu tandai siap antar.</p>
        </div>
        @include('catering.kitchen-mark')
    </header>

    @if (session('kitchen_notice'))
        <p class="notice kitchen-notice-ok" role="status">{{ session('kitchen_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="recap-filters kitchen-filters no-print">
        <nav class="recap-filter-group" aria-labelledby="kitchen-day-label">
            <p id="kitchen-day-label">Tanggal layanan</p>
            @foreach (['Hari ini' => $today, 'Besok' => $tomorrow] as $label => $date)
                <a href="{{ route('catering.panel.kitchen.recap', ['service_date' => $date, 'meal_session' => $filterSession]) }}"
                    @if (($selected['service_date'] ?? null) === $date) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="recap-filter-group" aria-labelledby="kitchen-session-label">
            <p id="kitchen-session-label">Sesi makan</p>
            @foreach ($mealSessions as $mealSession)
                <a href="{{ route('catering.panel.kitchen.recap', ['service_date' => $filterDate, 'meal_session' => $mealSession]) }}"
                    @if (($selected['meal_session'] ?? null) === $mealSession) aria-current="true" @endif>{{ ucfirst($mealSession) }}</a>
            @endforeach
        </nav>
        <form class="recap-date" method="get" action="{{ route('catering.panel.kitchen.recap') }}">
            <div>
                <label for="service-date">Tanggal lain</label>
                <input id="service-date" name="service_date" type="date" value="{{ $filterDate }}" required>
            </div>
            <input type="hidden" name="meal_session" value="{{ $filterSession }}">
            <button class="secondary" type="submit">Lihat tanggal</button>
        </form>
    </div>

    @if ($otherActiveSlots->isNotEmpty())
        <div class="kitchen-jump no-print">
            <span class="muted">Sesi lain dengan pesanan:</span>
            @foreach ($otherActiveSlots as $other)
                <a class="destination-action" href="{{ route('catering.panel.kitchen.recap', ['service_date' => $other['service_date'], 'meal_session' => $other['meal_session']]) }}">
                    {{ $other['label'] }} ({{ $other['badge'] }})
                </a>
            @endforeach
        </div>
    @endif

    @if ($selected !== null)
        <div class="kitchen-slot-bar">
            <p class="kitchen-slot-label">{{ \Illuminate\Support\Carbon::parse($selected['service_date'])->format('d/m/Y') }} · {{ ucfirst($selected['meal_session']) }}</p>
            @if ($publication !== null || ($temporary !== null && $temporary['total'] > 0))
                <button type="button" class="secondary no-print" data-kitchen-print>Cetak lembar produksi</button>
            @endif
        </div>
    @endif

    @if ($publication !== null)
        @php($progress = $publication->kitchenProgress)
        @php($stage = $progress?->status ?? 'waiting')
        <section class="kitchen-result kitchen-result--final" aria-labelledby="kitchen-recap-result">
            <div class="kitchen-result-head">
                <div>
                    <span class="status-pill status-pill--final">Acuan packing</span>
                    @if ($stage === 'ready')
                        <span class="status-pill status-pill--final">Siap diantar</span>
                    @elseif ($stage === 'cooking')
                        <span class="status-pill">Sedang dimasak</span>
                    @else
                        <span class="status-pill">Menunggu mulai masak</span>
                    @endif
                    <h2 id="kitchen-recap-result">Rekap terbitan {{ $publication->version }}</h2>
                    <p class="muted">Terbit {{ $publication->published_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.</p>
                </div>
                <p class="kitchen-total"><strong class="key-value">{{ $publication->total_portions }} porsi final</strong> · {{ count($publication->snapshot) }} pesanan</p>
            </div>

            <div class="kitchen-action-card no-print" aria-label="Langkah kerja Dapur">
                <ol class="kitchen-stepper">
                    <li @class(['is-done' => in_array($stage, ['cooking', 'ready'], true), 'is-current' => $stage === 'waiting'])>
                        <span>1</span> Terima &amp; mulai masak
                    </li>
                    <li @class(['is-done' => $stage === 'ready', 'is-current' => $stage === 'cooking'])>
                        <span>2</span> Kemas &amp; centang per pesanan
                    </li>
                    <li @class(['is-done' => $stage === 'ready'])>
                        <span>3</span> Selesai &amp; siap antar
                    </li>
                </ol>

                @if ($stage === 'waiting')
                    <p class="kitchen-next-step"><strong>Tugas Dapur sekarang:</strong> Periksa jumlah porsi dan foto menu di bawah, lalu tekan <strong>Mulai Masak</strong> agar Admin tahu produksi sudah berjalan.</p>
                    <form method="post" action="{{ route('catering.panel.kitchen.progress', $publication) }}" class="kitchen-action-form">
                        @csrf
                        <input type="hidden" name="stage" value="cooking">
                        <button type="submit" class="kitchen-cta">Mulai Masak &amp; Konfirmasi Terima Rekap</button>
                    </form>
                @elseif ($stage === 'cooking')
                    <p class="kitchen-next-step">
                        <strong>Sedang dimasak</strong> — dimulai pukul {{ $progress->started_at->setTimezone('Asia/Jakarta')->format('H:i') }} WIB oleh <strong>{{ $progress->starter->name }}</strong>.
                        Centang pesanan yang sudah dibungkus di bawah, lalu tekan tombol selesai bila seluruh paket siap diserahkan ke Pengantar.
                    </p>
                    <form method="post" action="{{ route('catering.panel.kitchen.progress', $publication) }}" class="kitchen-action-form">
                        @csrf
                        <input type="hidden" name="stage" value="ready">
                        <label for="kitchen-notes" class="kitchen-note-label">Catatan Dapur (opsional)</label>
                        <div class="kitchen-ready-row">
                            <input id="kitchen-notes" name="notes" type="text" maxlength="300" placeholder="Contoh: Semua bungkus sudah diberi nomor pesanan" value="{{ is_string(old('notes')) ? old('notes') : ($progress->notes ?? '') }}">
                            <button type="submit" class="kitchen-cta">Tandai Selesai Masak &amp; Siap Antar</button>
                        </div>
                    </form>
                @else
                    <div class="kitchen-ready-banner">
                        <p><strong>Produksi selesai &amp; siap diantar.</strong></p>
                        <p class="muted">
                            Mulai masak {{ $progress->started_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB ({{ $progress->starter->name }}) ·
                            Siap antar {{ $progress->ready_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB ({{ $progress->completer?->name ?? $progress->starter->name }}).
                            @if ($progress->notes)
                                <br>Catatan: {{ $progress->notes }}
                            @endif
                        </p>
                    </div>
                @endif
            </div>

            <h3>Total per paket</h3>
            @include('catering.kitchen-package-cards', ['lines' => $packageSummary['packages']])
            @if ($packageSummary['withoutDetails'] > 0)
                <div class="notice">
                    <p style="margin:0;"><strong>Tanpa rincian paket: {{ $packageSummary['withoutDetails'] }} porsi</strong>. Konfirmasi jenis paketnya ke Admin sebelum mulai memasak agar tidak salah menu.</p>
                </div>
            @endif

            @if ($activeMenuReference->isNotEmpty())
                <div class="kitchen-ref-box">
                    <h4>Referensi foto menu aktif sesi {{ ucfirst($selected['meal_session']) }}</h4>
                    <p class="muted">Pesanan di atas dicatat tanpa memilih paket. Berikut foto &amp; isi menu aktif saat ini sebagai bahan konfirmasi ke Admin:</p>
                    <ul class="kitchen-menu-grid">
                        @foreach ($activeMenuReference as $ref)
                            <li class="kitchen-menu-card">
                                <div class="kitchen-menu-media">
                                    @if ($ref['photo_url'] !== null)
                                        <img class="kitchen-menu-photo" src="{{ $ref['photo_url'] }}" alt="Foto {{ $ref['name'] }}" loading="lazy">
                                    @else
                                        <div class="kitchen-menu-placeholder" aria-hidden="true"><span>Belum ada foto</span></div>
                                    @endif
                                </div>
                                <div class="kitchen-menu-body">
                                    <p class="kitchen-menu-title"><strong>{{ $ref['name'] }}</strong></p>
                                    <p class="kitchen-menu-contents">{{ $ref['contents'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="kitchen-packing-head">
                <h3>Rincian per pesanan (Checklist packing)</h3>
                <span class="status-pill no-print" data-kitchen-pack-count>0 / {{ count($publication->snapshot) }} pesanan dikemas</span>
            </div>
            <ul class="kitchen-packing-list" data-kitchen-checklist="kitchen-pack-{{ $publication->id }}-v{{ $publication->version }}">
                @foreach ($publication->snapshot as $idx => $row)
                    <li class="kitchen-packing-item">
                        <label class="kitchen-pack-toggle">
                            <input type="checkbox" class="no-print" data-kitchen-check="order-{{ $row['order_id'] ?? $idx }}">
                            <span class="kitchen-pack-title">
                                <strong>Pesanan #{{ $row['order_id'] }}</strong>
                                <span class="kitchen-pack-meta"><strong>{{ $row['portions'] }} porsi</strong> · versi pesanan {{ $row['order_version'] }}</span>
                            </span>
                        </label>
                        @if (($row['packages'] ?? []) !== [])
                            <ul class="kitchen-pack-lines">
                                @foreach ($row['packages'] as $line)
                                    @php($thumb = $orderLinePhotoUrls[($row['order_id'] ?? 0).':'.($line['package_id'] ?? 0)] ?? $summaryPhotoUrls[md5(serialize([$line['package_id'] ?? 0, $line['name'] ?? '', $line['contents'] ?? '']))] ?? null)
                                    <li>
                                        @if ($thumb !== null)
                                            <img class="kitchen-pack-thumb" src="{{ $thumb }}" alt="Foto {{ $line['name'] }}" loading="lazy">
                                        @endif
                                        <div>
                                            <strong>{{ $line['name'] }}: {{ $line['portions'] }} porsi</strong>
                                            <div class="muted">{{ $line['contents'] }}</div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="muted kitchen-pack-empty">Belum ada rincian jenis paket — pastikan menu ke Admin sebelum dikemas.</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="muted">Membuka halaman ini tidak mencatat pemakaian resmi di catatan Admin; gunakan tombol aksi di atas untuk memperbarui progres Dapur.</p>
        </section>
    @elseif ($temporary !== null)
        <section class="kitchen-result" aria-labelledby="kitchen-recap-temporary">
            <span class="status-pill">Sesi terbuka</span>
            <h2 id="kitchen-recap-temporary">Rekap sementara</h2>
            <p><strong>Tugas Dapur sekarang:</strong> Gunakan estimasi jumlah &amp; foto menu di bawah untuk menyiapkan bahan baku. Jumlah masih bisa bertambah — tunggu Admin menerbitkan Rekap Final sebelum packing permanen.</p>
            @if ($temporary['total'] > 0)
                <p class="kitchen-total"><strong class="key-value">{{ $temporary['total'] }} porsi sementara</strong></p>
                <h3>Total per paket</h3>
                @include('catering.kitchen-package-cards', ['lines' => $temporary['summary']['packages']])
                @if ($temporary['summary']['withoutDetails'] > 0)
                    <p class="notice"><strong>Tanpa rincian paket: {{ $temporary['summary']['withoutDetails'] }} porsi</strong>. Konfirmasi jenis paketnya secara terpisah ke Admin.</p>
                @endif
                @if ($activeMenuReference->isNotEmpty())
                    <div class="kitchen-ref-box">
                        <h4>Referensi foto menu aktif sesi {{ ucfirst($selected['meal_session']) }}</h4>
                        <ul class="kitchen-menu-grid">
                            @foreach ($activeMenuReference as $ref)
                                <li class="kitchen-menu-card">
                                    <div class="kitchen-menu-media">
                                        @if ($ref['photo_url'] !== null)
                                            <img class="kitchen-menu-photo" src="{{ $ref['photo_url'] }}" alt="Foto {{ $ref['name'] }}" loading="lazy">
                                        @else
                                            <div class="kitchen-menu-placeholder" aria-hidden="true"><span>Belum ada foto</span></div>
                                        @endif
                                    </div>
                                    <div class="kitchen-menu-body">
                                        <p class="kitchen-menu-title"><strong>{{ $ref['name'] }}</strong></p>
                                        <p class="kitchen-menu-contents">{{ $ref['contents'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <p>Belum ada pesanan masuk pada sesi ini. Cek kembali nanti atau pilih sesi lain di atas.</p>
            @endif
        </section>
    @elseif ($selected !== null)
        <section class="kitchen-result" aria-labelledby="kitchen-waiting">
            <span class="status-pill">Sesi ditutup</span>
            <h2 id="kitchen-waiting">Menunggu rekap Admin</h2>
            <p>Sesi sudah ditutup. Belum ada rekap terbitan untuk tanggal dan sesi ini.</p>
            <p class="no-print"><a class="destination-action" href="{{ route('catering.panel.kitchen.recap', $selected) }}">Muat ulang halaman</a></p>
        </section>
    @endif

    <script src="{{ asset('catering/kitchen-checklist.js') }}" defer></script>
@endsection
