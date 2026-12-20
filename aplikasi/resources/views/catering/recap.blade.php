@extends('catering.layout')

@section('title', 'Pratinjau rekap final')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke daftar pesanan</a></p>
    <h1>Pratinjau rekap final</h1>
    <p>Hari ini dan besok tampil otomatis. Gunakan filter tanggal atau sesi untuk mempersempit rekap.</p>

    @if (session('recap_notice'))
        <p class="notice" role="status">{{ session('recap_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="recap-filters">
        <nav class="recap-filter-group" aria-labelledby="recap-date-label">
            <p id="recap-date-label">Tanggal layanan</p>
            @foreach (['Hari ini & besok' => null, 'Hari ini' => $today, 'Besok' => $tomorrow] as $label => $date)
                <a href="{{ route('catering.panel.recap', array_filter(['service_date' => $date, 'meal_session' => $filters['meal_session'] ?? null])) }}"
                    @if (($filters['service_date'] ?? null) === $date) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="recap-filter-group" aria-labelledby="recap-session-label">
            <p id="recap-session-label">Sesi makan</p>
            @foreach (['semua', ...$mealSessions] as $option)
                @php($session = $option === 'semua' ? null : $option)
                <a data-slot-session href="{{ route('catering.panel.recap', array_filter(['service_date' => $filters['service_date'] ?? null, 'meal_session' => $session])) }}"
                    @if (($filters['meal_session'] ?? null) === $session) aria-current="true" @endif>{{ $session === null ? 'Semua sesi' : ucfirst($session) }}</a>
            @endforeach
        </nav>
        <form class="recap-date" method="get" action="{{ route('catering.panel.recap') }}">
            <div>
                <label for="service-date">Tanggal lain</label>
                <input id="service-date" data-slot-date name="service_date" type="date" value="{{ $filters['service_date'] ?? '' }}" required>
            </div>
            @isset($filters['meal_session'])
                <input type="hidden" name="meal_session" value="{{ $filters['meal_session'] }}">
            @endisset
            <button class="secondary" type="submit">Lihat tanggal</button>
        </form>
    </div>

    <p class="notice slot-warning" data-slot-warning role="status" hidden>Tanggal baru belum diterapkan. Tekan <strong>Lihat tanggal</strong> atau pilih sesi sebelum finalisasi atau penerbitan rekap.</p>
    <script src="{{ asset('catering/package-slot.js') }}" defer></script>

    @forelse ($days as $date => $slots)
        <section class="panel-block">
            <h2>{{ match ($date) { $today => 'Hari ini · ', $tomorrow => 'Besok · ', default => 'Tanggal · ' } }}{{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }}</h2>
            @foreach ($slots as $slot)
                @include('catering.recap-slot', $slot)
            @endforeach
        </section>
    @empty
        <p class="panel-block">Filter belum valid. Pilih lagi tanggal atau sesi yang ingin dilihat.</p>
    @endforelse
@endsection
