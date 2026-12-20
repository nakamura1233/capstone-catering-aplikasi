@extends('catering.layout')

@section('title', 'Kelola akun')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke panel</a></p>
    <h1>Kelola akun</h1>
    @include('catering.account-feedback')

    <section class="panel-block" aria-labelledby="pending-mandors">
        <h2 id="pending-mandors">Mandor menunggu aktivasi</h2>
        <p>Sebelum mengaktifkan akun, cocokkan identitas serta email atau nomor HP Mandor melalui jalur yang sudah dikenal.</p>
        @if ($pendingMandors->isEmpty())
            <p>Tidak ada pendaftaran pada halaman ini.</p>
        @else
            <ul class="order-list">
                @foreach ($pendingMandors as $mandor)
                    <li>
                        <div>
                            <p><strong>{{ $mandor->name }}</strong></p>
                            @if ($mandor->email)
                                <p>Email: {{ $mandor->email }}</p>
                            @endif
                            @if ($mandor->phone)
                                <p>Nomor HP: {{ $mandor->phone }}</p>
                            @endif
                        </div>
                        <form method="post" action="{{ route('catering.panel.accounts.activate', $mandor) }}">
                            @csrf
                            <button type="submit" aria-label="Aktifkan Mandor {{ $mandor->name }}">Aktifkan Mandor</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($pendingMandors->hasPages())
            <nav class="pagination" aria-label="Halaman pendaftaran Mandor">
                @if ($pendingMandors->previousPageUrl())
                    <a href="{{ $pendingMandors->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                @if ($pendingMandors->nextPageUrl())
                    <a href="{{ $pendingMandors->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>

    <section class="panel-block" aria-labelledby="staff-account">
        <h2 id="staff-account">Buat akun staf</h2>
        <p>Gunakan kata sandi unik. Sampaikan hanya kepada pemilik akun melalui jalur pribadi yang aman.</p>
        <form method="post" action="{{ route('catering.panel.accounts.staff') }}" autocomplete="off">
            @csrf
            <label for="role">Peran</label>
            <select id="role" name="catering_role" required>
                <option value="">Pilih peran</option>
                @foreach ($staffRoles as $role => $label)
                    <option value="{{ $role }}" @selected(old('catering_role') === $role)>{{ $label }}</option>
                @endforeach
            </select>
            @include('catering.account-fields')
            <button type="submit">Buat akun staf</button>
        </form>
    </section>

    <section class="panel-block" aria-labelledby="registered-accounts">
        <h2 id="registered-accounts">Daftar akun terdaftar</h2>
        <p>Seluruh akun terdaftar di sistem (kata sandi tidak ditampilkan). Admin dapat menonaktifkan atau mengaktifkan kembali akun selain akun sendiri.</p>
        @if ($registeredAccounts->isEmpty())
            <p>Belum ada akun aktif.</p>
        @else
            <ul class="order-list">
                @foreach ($registeredAccounts as $item)
                    <li>
                        <div>
                            <p>
                                <strong>{{ $item->name }}</strong> ·
                                <span @class(['status-pill', 'status-pill--final' => $item->catering_active])>{{ ucfirst($item->catering_role) }} · {{ $item->catering_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </p>
                            @if ($item->email)
                                <p>Email: {{ $item->email }}</p>
                            @endif
                            @if ($item->phone)
                                <p>Nomor HP: {{ $item->phone }}</p>
                            @endif
                        </div>
                        @if ((int) $item->id !== (int) auth('web')->id())
                            <form method="post" action="{{ route('catering.panel.accounts.status', $item) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="active" value="{{ $item->catering_active ? '0' : '1' }}">
                                <button class="secondary" type="submit">{{ $item->catering_active ? 'Nonaktifkan' : 'Aktifkan kembali' }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
