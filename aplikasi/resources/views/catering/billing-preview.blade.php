@extends('catering.layout')

@section('title', $isPackageOrder ? 'Simulasi nilai paket' : 'Pratinjau draf tagihan')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel.orders.show', $order) }}">Kembali ke detail pesanan</a></p>
    <h1>{{ $isPackageOrder ? 'Simulasi nilai paket' : 'Pratinjau draf tagihan' }}</h1>
    <p>{{ $order->mandor->name }} · {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</p>
    <p class="notice">{{ $isPackageOrder ? 'Bukan tagihan resmi atau bukti penerimaan. Harga mengikuti pesanan, bukan penetapan tarif resmi. Tidak ada piutang yang dibuat.' : 'Hanya untuk simulasi. Tidak menerbitkan tagihan, tidak menambah piutang, dan tidak menyimpan harga.' }}</p>
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if ($basis['portions'] === null)
        <p><strong>Perhitungan ditahan.</strong> {{ $basis['basis'] }}</p>
    @else
        <p>Dasar jumlah: <strong>{{ $basis['portions'] }} porsi</strong> dari {{ $order->portions }} porsi acuan.</p>
        <p>{{ $basis['basis'] }}</p>
        @if ($isPackageOrder)
            <ul class="history">
                @foreach ($basis['lines'] as $line)
                    <li><strong>{{ $line['name'] }}</strong><br>{{ $line['portions'] }} porsi × Rp{{ number_format($line['unit_price'], 0, ',', '.') }} = Rp{{ number_format($line['subtotal'], 0, ',', '.') }}</li>
                @endforeach
            </ul>
        @else
            <form method="post" action="{{ route('catering.panel.orders.billing-preview', $order) }}">
                @csrf
                <label for="unit-price">Harga satuan simulasi (Rp)</label>
                <input id="unit-price" name="unit_price" type="number" inputmode="numeric" min="1" max="{{ $maxUnitPrice }}" step="1" value="{{ is_scalar(old('unit_price', $unitPrice)) ? old('unit_price', $unitPrice) : '' }}" required>
                <button type="submit">Hitung pratinjau</button>
            </form>
        @endif
        @if ($total !== null)
            <p role="status"><strong>Total simulasi: Rp{{ number_format($total, 0, ',', '.') }}</strong></p>
        @endif
    @endif
@endsection
