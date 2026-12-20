@extends('catering.layout')

@section('title', 'Bukti penerimaan paket')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel.orders.show', $order) }}">Kembali ke detail pesanan</a></p>
    <h1>Bukti penerimaan paket</h1>
    <p>{{ $order->mandor->name }} · {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</p>
    <p class="notice">Catatan pemeriksaan Admin. Bukan tanda tangan penerima, tagihan resmi, atau penetapan piutang.</p>
    @include('catering.delivery-photo-links')

    @if (session('package_acceptance_notice'))
        <p class="notice" role="status">{{ session('package_acceptance_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if ($acceptance)
        <h2>Catatan tersimpan</h2>
        @include('catering.recap-package-lines', ['lines' => $acceptance->packages])
        @if ($acceptance->evidence_method === \App\Models\CateringPackageAcceptance::PHOTOS)
            <p>{{ $acceptance->source_note }}</p>
        @else
            <p>Penerima yang mengonfirmasi: {{ $acceptance->recipient_label }}.</p>
            <p>Rujukan bukti: {{ $acceptance->source_note }}</p>
        @endif
        <p>Dicatat oleh {{ $acceptance->recorder->name }} pada {{ $acceptance->recorded_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
    @elseif ($lines === null)
        <p>{{ $basis }}</p>
    @elseif ($photosAvailable)
        <h2>Cocokkan foto dan jumlah paket</h2>
        <p>{{ $basis }}</p>
        @include('catering.recap-package-lines', ['lines' => $lines])
        <p>Sahkan hanya setelah memeriksa foto dan jumlah sampai. Jika bukti tidak cocok, jangan sahkan.</p>
        <form method="post" action="{{ route('catering.panel.orders.package-acceptance', $order) }}">
            @csrf
            <input type="hidden" name="evidence_method" value="photos">
            <button type="submit">Sahkan penerimaan dari foto</button>
        </form>
    @else
        <h2>Cocokkan dengan bukti dari penerima</h2>
        <p>{{ $basis }}</p>
        @include('catering.recap-package-lines', ['lines' => $lines])
        <p>Simpan hanya jika Mandor atau wakilnya sudah mengonfirmasi jumlah tiap paket di atas. Jika berbeda atau belum ada bukti, jangan simpan.</p>
        <form method="post" action="{{ route('catering.panel.orders.package-acceptance', $order) }}">
            @csrf
            <label for="recipient-label">Nama atau sebutan penerima</label>
            <input id="recipient-label" name="recipient_label" maxlength="120" value="{{ is_string(old('recipient_label')) ? old('recipient_label') : '' }}" required>
            <label for="source-note">Rujukan bukti</label>
            <textarea id="source-note" name="source_note" rows="2" maxlength="500" aria-describedby="source-note-help" required>{{ is_string(old('source_note')) ? old('source_note') : '' }}</textarea>
            <p class="muted" id="source-note-help">Tulis rujukan singkat yang dapat diperiksa kembali, tanpa menyalin isi chat atau nomor pribadi.</p>
            <label><input name="quantities_match" type="checkbox" value="1" style="width:auto; min-height:auto" required> Saya sudah memeriksa bahwa jumlah tiap paket cocok.</label>
            <p class="muted">Catatan pertama tidak bisa ditimpa dari panel.</p>
            <button type="submit">Simpan bukti penerimaan</button>
        </form>
    @endif
@endsection
