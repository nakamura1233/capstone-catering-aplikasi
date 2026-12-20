@extends('catering.layout')

@section('title', 'Ubah paket menu')

@section('content')
    <p><a href="{{ route('catering.panel.packages') }}">Kembali ke katalog paket</a></p>
    <h1>Ubah paket menu</h1>
    <p class="muted">Perubahan hanya berlaku untuk pesanan baru. Pesanan yang sudah tercatat tetap menyimpan nama, isi, dan harga lama.</p>
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <form method="post" enctype="multipart/form-data" action="{{ route('catering.panel.packages.update', $package) }}">
        @csrf
        @method('PATCH')
        @include('catering.daily-package-fields')
        <button type="submit">Simpan perubahan</button>
    </form>
@endsection
