@extends('catering.layout')

@section('title', 'Katalog paket menu')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke panel</a></p>
    <h1>Katalog paket menu</h1>
    <p>Paket yang berstatus <strong>Aktif</strong> otomatis tampil setiap hari di halaman pesan Mandor (default <strong>Siang &amp; Sore</strong>). Jika besok tidak memasak paket tertentu, cukup klik <strong>Nonaktifkan</strong> tanpa menghapus data pesanan lama.</p>
    @if (session('menu_notice'))
        <p class="notice" role="status">{{ session('menu_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="recap-filters">
        <nav class="recap-filter-group" aria-labelledby="package-session-filter">
            <p id="package-session-filter">Filter sesi berlaku</p>
            <a href="{{ route('catering.panel.packages') }}" @if ($activeFilter === null) aria-current="true" @endif>Semua paket</a>
            @foreach ($sessionOptions as $key => $label)
                <a href="{{ route('catering.panel.packages', ['sesi' => $key]) }}" @if ($activeFilter === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    <section class="panel-block" aria-labelledby="packages-list">
        <h2 id="packages-list">Daftar paket menu</h2>
        @if ($packages->isEmpty())
            <p>Belum ada paket menu. Tambahkan paket di formulir bawah agar Mandor bisa memesan.</p>
        @else
            <ul class="package-cards">
                @foreach ($packages as $package)
                    <li>
                        @include('catering.package-photo')
                        <p>
                            <strong>{{ $package->name }}</strong>
                        </p>
                        <p>
                            <span @class(['status-pill', 'status-pill--final' => $package->active])>{{ $package->active ? 'Aktif' : 'Nonaktif' }}</span>
                            <span class="muted">· {{ $package->sessionLabel() }}</span>
                        </p>
                        <p>{{ $package->contents }} · <strong>Rp{{ number_format($package->unit_price, 0, ',', '.') }}</strong> per porsi</p>
                        <div class="package-card-footer">
                            <div class="actions">
                                <a class="destination-action" href="{{ route('catering.panel.packages.edit', $package) }}" aria-label="Ubah {{ $package->name }}">Ubah paket</a>
                                <form method="post" action="{{ route('catering.panel.packages.status', $package) }}" style="margin:0;">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="active" value="{{ $package->active ? '0' : '1' }}">
                                    <button class="secondary" style="margin:0;" type="submit" aria-label="{{ $package->active ? 'Nonaktifkan' : 'Aktifkan' }} {{ $package->name }}">{{ $package->active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($packages->hasPages())
            <nav class="pagination" aria-label="Halaman paket">
                @if ($packages->previousPageUrl())
                    <a href="{{ $packages->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                @if ($packages->nextPageUrl())
                    <a href="{{ $packages->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>

    <section class="panel-block" aria-labelledby="new-package-title">
        <h2 id="new-package-title">Tambah paket menu baru</h2>
        <p class="muted">Paket baru langsung aktif dan berlaku terus setiap hari sampai Admin menonaktifkannya.</p>
        <form method="post" enctype="multipart/form-data" action="{{ route('catering.panel.packages.store') }}">
            @csrf
            @include('catering.daily-package-fields', ['package' => null, 'sessionOptions' => $sessionOptions])
            <button type="submit">Simpan paket menu</button>
        </form>
    </section>
@endsection
