@extends('catering.layout')

@section('title', 'Masuk')

@section('content')
    <h1>Masuk ke sistem katering</h1>
    <p>Baru mendaftar sebagai Mandor? Hubungi Admin untuk mengaktifkan akunmu sebelum masuk.</p>

    @include('catering.account-feedback')

    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label for="identifier">Email atau nomor HP</label>
        <input id="identifier" name="identifier" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" value="{{ is_string(old('identifier')) ? old('identifier') : '' }}" required>
        @include('catering.password-field', [
            'fieldId' => 'password', 'fieldName' => 'password', 'label' => 'Kata sandi',
            'autocomplete' => 'current-password', 'maximum' => 255,
        ])
        <button type="submit">Masuk</button>
    </form>
    <p>Belum punya akun Mandor? <a href="{{ route('catering.register') }}">Daftar sebagai Mandor</a>.</p>
    <p><a href="{{ route('catering.profile') }}">Profil PT Idha Boga Pangan Mandiri</a></p>
@endsection
