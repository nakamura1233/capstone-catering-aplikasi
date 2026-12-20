@extends('catering.layout')

@section('title', 'Pesan paket harian')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke daftar pesanan</a></p>
    <h1>Pesan paket harian</h1>
    <p>Pilih tanggal layanan, lalu tekan Siang atau Sore untuk melihat paket yang tersedia. Isi jumlah porsi hanya pada paket yang kamu inginkan.</p>
    @if ($filterError !== '')
        <p class="notice" role="alert">{{ $filterError }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @include('catering.package-slot-filters', ['filterRoute' => 'catering.panel.package-order', 'selectedSlot' => $slot])

    @if ($slot !== null)
        <section class="panel-block" aria-labelledby="available-packages-title">
            <h2 id="available-packages-title">Paket sesi {{ ucfirst($slot['meal_session']) }} · {{ \Illuminate\Support\Carbon::parse($slot['service_date'])->format('d/m/Y') }}</h2>
            @if ($held)
                <p class="notice" role="status">{{ \App\Domain\Orders\CateringCreditReview::HOLD_NOTICE }}</p>
            @elseif ($isPastDate)
                <p class="notice">Tanggal layanan sudah lewat. Pesanan baru hanya dapat diajukan mulai hari ini.</p>
            @else
                @if ($existingOrder !== null)
                    <p class="notice">
                        Pesanan {{ ucfirst($slot['meal_session']) }} sudah tercatat ({{ $existingOrder->portions }} porsi).
                        <a href="{{ route('catering.panel.orders.show', $existingOrder) }}">Lihat pesanan ini</a>.
                        @if ($hasAddablePackage)
                            Kamu bisa menambah paket langsung ke pesanan ini sebelum <strong>{{ $additionCutoffLabel }}</strong> selama sesi belum difinalkan Admin. Tambahan langsung terlihat di rekap sementara Dapur.
                        @elseif ($canAddToExistingOrder)
                            Semua paket aktif di sesi ini sudah berubah isi atau harganya sejak pesanan awal, sehingga tidak dapat digabung ke pesanan yang sama.
                        @elseif ($existingOrderLocked)
                            Sesi sudah difinalkan atau kiriman sudah berjalan; menu tetap tampil, tetapi tombol tambah sudah ditutup.
                        @elseif (! $beforeAdditionCutoff)
                            <strong>Batas tambahan sudah lewat</strong> ({{ $additionCutoffLabel }}). Menu tetap tampil, tetapi tombol tambah sudah ditutup.
                        @elseif (! $existingHasPackageLines)
                            Pesanan ini dibuat tanpa rincian paket, sehingga tidak dapat ditambah dari katalog paket.
                        @endif
                    </p>
                @elseif ($closed)
                    <p class="notice">Sesi sudah ditutup. Menu tetap tampil sebagai referensi, tetapi pemesanan baru sudah ditutup.</p>
                @elseif (! $beforeAdditionCutoff)
                    <p class="notice"><strong>Batas pemesanan sesi {{ ucfirst($slot['meal_session']) }} sudah lewat</strong> ({{ $additionCutoffLabel }}). Menu tetap tampil, tetapi pemesanan baru sudah ditutup.</p>
                @elseif ($packages->isNotEmpty())
                    <p class="muted">Pemesanan dan tambahan sesi {{ ucfirst($slot['meal_session']) }} dibuka sampai sebelum <strong>{{ $additionCutoffLabel }}</strong> selama sesi belum difinalkan Admin.</p>
                @endif

                @if ($packages->isEmpty())
                    <p class="notice">Belum ada paket aktif untuk sesi {{ ucfirst($slot['meal_session']) }}. Hubungi Admin untuk mengaktifkan paket sesi tersebut.</p>
                @else
                    @if ($packages->contains(fn ($package) => str_ends_with($package->name, ' · Demo')))
                        <p class="notice">Paket bertanda Demo memakai foto referensi dan harga simulasi, bukan menu resmi. <a href="{{ asset('catering/kredit-foto-menu.html') }}">Lihat kredit foto</a>.</p>
                    @endif
                    @if ($canCreateNewOrder || $hasAddablePackage)
                        <form method="post" action="{{ route('catering.panel.package-order.store') }}" data-package-order data-slot-mutation>
                            @csrf
                            <input type="hidden" name="service_date" value="{{ $slot['service_date'] }}">
                            <input type="hidden" name="meal_session" value="{{ $slot['meal_session'] }}">
                            @if ($hasAddablePackage)
                                <input type="hidden" name="expected_portions" value="{{ $existingOrder->portions }}">
                            @endif
                            <ul class="package-cards">
                                @php($inputIndex = 0)
                                @foreach ($packages as $package)
                                    @php($isChangedExisting = isset($changedExistingPackageIds[$package->id]))
                                    <li>
                                        @include('catering.package-photo')
                                        <p><strong>{{ $package->name }}</strong></p>
                                        <p id="package-info-{{ $package->id }}">{{ $package->contents }} · <strong>Rp{{ number_format($package->unit_price, 0, ',', '.') }}</strong> per porsi.</p>
                                        @if (isset($existingPortionsByPackage[$package->id]))
                                            <p class="muted">Sudah di pesanan ini: {{ $existingPortionsByPackage[$package->id] }} porsi.</p>
                                        @endif
                                        @if ($isChangedExisting)
                                            <p class="muted">Isi atau harga paket sudah berubah sejak pesanan awal; tidak dapat digabung ke baris yang sama.</p>
                                        @else
                                            <input type="hidden" name="items[{{ $inputIndex }}][package_id]" value="{{ $package->id }}">
                                            <input type="hidden" id="package-fingerprint-{{ $package->id }}" name="items[{{ $inputIndex }}][fingerprint]" value="{{ $package->fingerprint() }}">
                                            <div class="package-card-footer">
                                                <label for="package-quantity-{{ $package->id }}">{{ $hasAddablePackage ? 'Tambah jumlah' : 'Jumlah' }} {{ $package->name }}</label>
                                                <input id="package-quantity-{{ $package->id }}" name="items[{{ $inputIndex }}][portions]" type="number" inputmode="numeric" min="1" max="{{ \App\Models\CateringOrder::MAX_PORTIONS }}" step="1" aria-describedby="package-info-{{ $package->id }}" value="{{ $oldPortions[$package->id] ?? '' }}" data-package-price="{{ $package->unit_price }}">
                                            </div>
                                            @php($inputIndex++)
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <p data-package-estimate hidden>{{ $hasAddablePackage ? 'Perkiraan tambahan:' : 'Perkiraan pesanan:' }} <output aria-live="polite"></output></p>
                            @if ($canCreateNewOrder)
                                @include('catering.destination-fields')
                            @endif
                            <p class="order-confirmation"><strong>Tanggal pesanan: {{ \Illuminate\Support\Carbon::parse($slot['service_date'])->format('d/m/Y') }} · {{ ucfirst($slot['meal_session']) }}</strong></p>
                            <button type="submit">{{ $hasAddablePackage ? 'Tambah paket ke pesanan ini' : 'Kirim pesanan '.ucfirst($slot['meal_session']) }}</button>
                        </form>
                        <script src="{{ asset('catering/package-order.js') }}" defer></script>
                    @else
                        <ul class="package-cards">
                            @foreach ($packages as $package)
                                <li>
                                    @include('catering.package-photo')
                                    <p><strong>{{ $package->name }}</strong></p>
                                    <p>{{ $package->contents }} · <strong>Rp{{ number_format($package->unit_price, 0, ',', '.') }}</strong> per porsi.</p>
                                    @if (isset($existingPortionsByPackage[$package->id]))
                                        <p class="muted">Sudah di pesanan ini: {{ $existingPortionsByPackage[$package->id] }} porsi.</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            @endif
            @if ($availableSlots->isNotEmpty())
                <div class="panel-block">
                    <p><strong>Sesi lain yang sudah punya paket aktif dan belum kamu pesan:</strong></p>
                    <div class="actions">
                        @foreach ($availableSlots as $avail)
                            <a class="destination-action" href="{{ route('catering.panel.package-order', ['service_date' => $avail['service_date'], 'meal_session' => $avail['meal_session']]) }}">
                                {{ $avail['label'] }} →
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    @endif
@endsection
