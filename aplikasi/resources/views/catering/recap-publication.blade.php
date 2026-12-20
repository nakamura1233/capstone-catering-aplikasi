@extends('catering.layout')

@section('title', 'Rekap terbitan')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel.recap', ['service_date' => $publication->service_date, 'meal_session' => $publication->meal_session]) }}">Kembali ke pratinjau rekap</a></p>
    <h1>Rekap terbitan {{ $publication->version }}</h1>
    <p>{{ $publication->service_date }} · {{ ucfirst($publication->meal_session) }}</p>
    <p>Diterbitkan oleh <strong>{{ $publication->publisher->name }}</strong> pada {{ $publication->published_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>

    @if (session('recap_use_notice'))
        <p class="notice" role="status">{{ session('recap_use_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section class="panel-block" aria-labelledby="published-orders">
        <h2 id="published-orders">Rincian terbitan</h2>
        <p><strong>{{ $publication->total_portions }} porsi final</strong> · {{ count($publication->snapshot) }} pesanan</p>
        @include('catering.recap-package-totals')
        <h3>Rincian per pesanan</h3>
        <ul class="order-list">
            @foreach ($publication->snapshot as $row)
                <li>
                    <p>Pesanan #{{ $row['order_id'] }} · {{ $row['mandor_name'] }}</p>
                    <p><strong>{{ $row['portions'] }} porsi</strong> · versi {{ $row['order_version'] }}</p>
                    @include('catering.recap-package-lines', ['lines' => $row['packages'] ?? []])
                </li>
            @endforeach
        </ul>
    </section>

    <section class="panel-block" aria-labelledby="kitchen-progress">
        <h2 id="kitchen-progress">Status produksi di panel Dapur</h2>
        @if ($publication->kitchenProgress?->status === 'ready')
            <p><span class="status-pill status-pill--final">Siap diantar</span></p>
            <p>Mulai masak <strong>{{ $publication->kitchenProgress->started_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</strong> ({{ $publication->kitchenProgress->starter->name }}) · Selesai &amp; siap antar <strong>{{ $publication->kitchenProgress->ready_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</strong> ({{ $publication->kitchenProgress->completer?->name ?? $publication->kitchenProgress->starter->name }}).</p>
            @if ($publication->kitchenProgress->notes)
                <p>Catatan Dapur: {{ $publication->kitchenProgress->notes }}</p>
            @endif
        @elseif ($publication->kitchenProgress?->status === 'cooking')
            <p><span class="status-pill">Sedang dimasak</span></p>
            <p>Dikonfirmasi mulai masak oleh <strong>{{ $publication->kitchenProgress->starter->name }}</strong> pada {{ $publication->kitchenProgress->started_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.</p>
        @else
            <p class="muted">Dapur belum menekan tombol Mulai Masak pada terbitan ini.</p>
        @endif
    </section>

    <section class="panel-block" aria-labelledby="recap-use">
        <h2 id="recap-use">Pemakaian pertama oleh Dapur</h2>
        @if ($publication->firstUse)
            <p>Dilaporkan dipakai pada <strong>{{ $publication->firstUse->used_at->format('d/m/Y H:i') }}</strong> ({{ config('app.timezone') }}).</p>
            <p>Dicatat oleh <strong>{{ $publication->firstUse->recorder->name }}</strong> pada {{ $publication->firstUse->recorded_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
            <p>Dasar konfirmasi: {{ $publication->firstUse->confirmation }}</p>
        @else
            <p>Pemakaian oleh Dapur belum dicatat.</p>
            @can('recordRecapUse', \App\Models\CateringOrder::class)
                <p id="use-help">Isi hanya jika Dapur mengonfirmasi bahwa terbitan {{ $publication->version }} benar-benar dipakai. Catatan pertama tidak bisa ditimpa dari panel.</p>
                <form method="post" action="{{ route('catering.panel.recap.use', $publication) }}" aria-describedby="use-help">
                    @csrf
                    <label for="used-at">Waktu pemakaian ({{ config('app.timezone') }})</label>
                    <input id="used-at" type="datetime-local" name="used_at" value="{{ is_string(old('used_at')) ? old('used_at') : now()->format('Y-m-d\TH:i') }}" required>
                    <label for="confirmation">Dasar konfirmasi Dapur</label>
                    <textarea id="confirmation" name="confirmation" rows="3" maxlength="500" required>{{ is_string(old('confirmation')) ? old('confirmation') : '' }}</textarea>
                    <button type="submit">Catat pemakaian pertama</button>
                </form>
            @endcan
        @endif
    </section>
@endsection
