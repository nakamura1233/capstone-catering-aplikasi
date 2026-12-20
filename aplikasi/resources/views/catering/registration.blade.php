@extends('catering.layout')

@section('title', 'Daftar sebagai Mandor')

@section('content')
    <h1>Daftar sebagai Mandor</h1>
    <p>Isi email atau nomor HP milikmu. Boleh isi keduanya. Akun baru bisa dipakai setelah diaktifkan oleh Admin.</p>
    @include('catering.account-feedback')
    <form method="post" action="{{ route('catering.register.store') }}">
        @csrf
        @include('catering.account-fields', ['emailRequired' => false])
        <button type="submit">Daftar sebagai Mandor</button>
    </form>
    <p><a href="{{ route('login') }}">Kembali ke halaman masuk</a> · <a href="{{ route('catering.profile') }}">Profil PT Idha Boga Pangan Mandiri</a></p>
@endsection
