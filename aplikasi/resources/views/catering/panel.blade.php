@extends('catering.layout')

@section('title', 'Pesanan katering')
@section('main-class', 'wide')

@section('content')
    <div class="panel-header{{ $isAdmin ? ' admin-overview' : '' }}">
        <div>
            @if ($isAdmin)<p class="admin-kicker">PANEL ADMIN</p>@endif
            <h1>{{ $isAdmin ? 'Pemantauan pesanan' : 'Pesanan saya' }}</h1>
            <p>Masuk sebagai <strong>{{ $account->name }}</strong> ({{ ucfirst($account->catering_role) }}).</p>
            @unless ($isAdmin)
                <p><a href="#order-history">Lihat riwayat semua pesanan</a> · <a href="{{ route('catering.profile') }}">Profil PT Idha Boga Pangan Mandiri</a></p>
            @endunless
        </div>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Keluar</button>
        </form>
    </div>

    @if ($isAdmin)
        <nav class="admin-menu" aria-labelledby="admin-menu-title">
            <h2 id="admin-menu-title">Menu operasional</h2>
            <div class="admin-menu-grid">
                @can('manage-catering-menu')
                    @include('catering.admin-menu-link', ['url' => route('catering.panel.packages'), 'title' => 'Katalog paket menu', 'description' => 'Atur menu tetap, harga, foto, & status aktif', 'icon' => 'M4 5h16v14H4z M12 5v14 M4 10h8', 'primary' => true])
                @endcan
                @can('viewRecap', \App\Models\CateringOrder::class)
                    @php($recapDesc = (($adminSummary['submittedOrders'] ?? 0) > 0 ? $adminSummary['submittedOrders'].' pengajuan belum final' : (($adminSummary['awaitingDispatch'] ?? 0) > 0 ? $adminSummary['awaitingDispatch'].' final menunggu berangkat' : 'Periksa jumlah per sesi')))
                    @include('catering.admin-menu-link', ['url' => route('catering.panel.recap'), 'title' => 'Lihat pratinjau rekap final', 'description' => $recapDesc, 'icon' => 'M6 3h12v18H6z M9 8h6 M9 12h6 M9 16h4'])
                @endcan
                @can('reviewDelivery', \App\Models\CateringOrder::class)
                    @php($reviewDesc = ($adminSummary['pendingReviews'] ?? 0) > 0 ? $adminSummary['pendingReviews'].' kiriman menunggu diperiksa' : 'Periksa bukti dan jumlah tiba')
                    @include('catering.admin-menu-link', ['url' => route('catering.panel.delivery.reviews'), 'title' => 'Antrean pemeriksaan kiriman', 'description' => $reviewDesc, 'icon' => 'M3 6h11v11H3z M14 10h4l3 4v3h-7 M8 17a2 2 0 1 1-4 0 M20 17a2 2 0 1 1-4 0'])
                    @if ($isDemo)
                        @php($ledgerDesc = ($adminSummary['unpaidInvoices'] ?? 0) > 0 ? $adminSummary['unpaidInvoices'].' belum lunas · Rp'.number_format($adminSummary['totalOutstanding'], 0, ',', '.').(($adminSummary['pendingDeposits'] ?? 0) > 0 ? ' · '.$adminSummary['pendingDeposits'].' setoran menunggu' : '') : (($adminSummary['pendingDeposits'] ?? 0) > 0 ? $adminSummary['pendingDeposits'].' setoran tunai menunggu' : 'Lihat & catat pembayaran utang'))
                        @include('catering.admin-menu-link', ['url' => route('catering.panel.demo-invoices'), 'title' => 'Daftar tagihan & piutang', 'description' => $ledgerDesc, 'icon' => 'M4 5h16v14H4z M4 9h16 M8 14h4 M15 14h2'])
                    @endif
                @endcan
                @can('manage-catering-accounts')
                    @if (\App\Domain\Orders\CateringCreditReview::enabled())
                        @include('catering.admin-menu-link', ['url' => route('catering.panel.credit-review'), 'title' => 'Tinjauan tunggakan', 'description' => 'Tinjau izin pesan Mandor', 'icon' => 'M5 5h14v14H5z M5 9h14 M12 12v3 M12 17h.01'])
                    @endif
                    @php($accountDesc = ($adminSummary['pendingMandors'] ?? 0) > 0 ? $adminSummary['pendingMandors'].' Mandor menunggu aktivasi' : 'Aktifkan Mandor dan buat akun staf')
                    @include('catering.admin-menu-link', ['url' => route('catering.panel.accounts'), 'title' => 'Kelola akun', 'description' => $accountDesc, 'icon' => 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0z M5 20v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2'])
                @endcan
            </div>
        </nav>
    @endif

    @if (! $isAdmin && $isDemo && $mandorDebtSummary !== null && $mandorDebtSummary['totalInvoices'] > 0)
        <div class="kitchen-entry" aria-label="Ringkasan tagihan Mandor">
            <div>
                <h3>{{ $mandorDebtSummary['outstanding'] > 0 ? 'Sisa tagihan saya: Rp'.number_format($mandorDebtSummary['outstanding'], 0, ',', '.') : 'Semua tagihan tercatat sudah lunas' }}</h3>
                <p>
                    @if ($mandorDebtSummary['unpaidCount'] > 0)
                        {{ $mandorDebtSummary['unpaidCount'] }} tagihan belum lunas{{ $mandorDebtSummary['overdueCount'] > 0 ? ' ('.$mandorDebtSummary['overdueCount'].' lewat jatuh tempo)' : '' }}.
                    @else
                        {{ $mandorDebtSummary['totalInvoices'] }} tagihan selesai dibayar.
                    @endif
                </p>
            </div>
            <a class="kitchen-button" href="{{ route('catering.panel.demo-invoices') }}">Lihat tagihan &amp; sisa utang <span aria-hidden="true">→</span></a>
        </div>
    @endif

    @if (! $isAdmin && \App\Domain\Orders\CateringCreditReview::isHeld($account))
        <p class="notice" role="status">{{ \App\Domain\Orders\CateringCreditReview::HOLD_NOTICE }} Riwayat dan tagihan masih bisa dilihat.</p>
    @elseif (! $isAdmin)
        <section class="panel-block" aria-labelledby="new-order">
            <h2 id="new-order">Ajukan pesanan</h2>
            <div class="kitchen-entry">
                <div>
                    <h3>Pilih menu dan porsi</h3>
                    @if ($nextPackageSlot !== null)
                        <p>Paket bergambar tersedia untuk <strong>{{ $nextPackageSlot['label'] }}</strong> — lihat foto, isi paket, dan harga sebelum memesan.</p>
                    @else
                        <p>Lihat foto, isi paket, dan harga sebelum memesan.</p>
                    @endif
                </div>
                <a class="kitchen-button" href="{{ $nextPackageSlot !== null ? route('catering.panel.package-order', ['service_date' => $nextPackageSlot['service_date'], 'meal_session' => $nextPackageSlot['meal_session']]) : route('catering.panel.package-order') }}">Pesan paket harian <span aria-hidden="true">→</span></a>
            </div>

            @if (session('order_notice'))
                <p class="notice" role="status">{{ session('order_notice') }}</p>
            @endif
            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            <details @if ($errors->any()) open @endif>
            <summary>Pesan berdasarkan jumlah saja</summary>
            <p class="muted">Hanya untuk tanggal dan sesi tanpa katalog paket.</p>
            <form method="post" action="{{ route('catering.panel.orders.store') }}">
                @csrf
                <div class="fields">
                    <div>
                        <label for="service_date">Tanggal layanan</label>
                        <input id="service_date" name="service_date" type="date" min="{{ now('Asia/Jakarta')->toDateString() }}" value="{{ is_string(old('service_date')) ? old('service_date') : now('Asia/Jakarta')->toDateString() }}" required>
                    </div>
                    <div>
                        <label for="meal_session">Sesi makan</label>
                        <select id="meal_session" name="meal_session" required>
                            <option value="">Pilih sesi</option>
                            @foreach ($mealSessions as $mealSession)
                                <option value="{{ $mealSession }}" @selected(old('meal_session') === $mealSession)>{{ ucfirst($mealSession) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="portions">Jumlah porsi</label>
                        <input id="portions" name="portions" type="number" inputmode="numeric" min="1" max="{{ $maxPortions }}" step="1" value="{{ is_scalar(old('portions')) ? old('portions') : '' }}" required>
                    </div>
                </div>
                @include('catering.destination-fields')
                <button type="submit">Kirim pengajuan</button>
            </form>
            </details>
        </section>
    @endif

    <section class="panel-block" aria-labelledby="order-history">
        <h2 id="order-history">Daftar pesanan tercatat</h2>
        <ul class="order-list">
            @foreach ($orders as $order)
                <li>
                    <div>
                        <p><strong><a href="{{ route('catering.panel.orders.show', $order) }}">{{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</a></strong></p>
                        @if ($isAdmin)
                            <p class="muted">{{ $order->mandor->name }}</p>
                        @endif
                    </div>
                    <div>
                        <p><strong>{{ $order->portions }} porsi</strong></p>
                        <p class="{{ $isAdmin ? 'status-pill'.($order->status === 'final' ? ' status-pill--final' : '') : 'muted' }}">
                            @if ($order->status === 'final')
                                Final · versi {{ $order->final_version }}
                            @elseif ($order->status === 'submitted')
                                Diajukan — belum final
                            @else
                                Status belum dikenali
                            @endif
                        </p>
                        @if ($order->dispatched_at !== null)
                            <p><strong>{{ $order->dispatchRecord?->progressLabel(includeRecipientDiscrepancy: $isAdmin) ?? 'Sedang diantar' }}</strong>@if ($isAdmin && $order->dispatchRecord?->courier) · {{ $order->dispatchRecord->courier->name }}@elseif ($isAdmin && $order->dispatchRecord && $order->dispatchRecord->courier_id === null) · <span class="muted">Belum pilih Pengantar</span>@endif</p>
                        @elseif ($isAdmin && $order->status === 'final')
                            <p class="muted">{{ $order->hasDeliveryDestination() ? 'Belum diberangkatkan · buka detail untuk kirim' : 'Tujuan pengantaran belum dilengkapi Mandor' }}</p>
                        @endif
                        @if ($isDemo && $order->demoInvoice)
                            @php($invBal = max(0, $order->demoInvoice->total - (int) ($order->demoInvoice->payments_sum_amount ?? 0)))
                            @php($invOverdue = $invBal > 0 && $order->demoInvoice->due_on !== null && $order->demoInvoice->due_on->lt($todayWib))
                            <p class="ledger-pill-row">
                                <a href="{{ route('catering.panel.orders.demo-invoice', $order) }}">
                                    <span class="status-pill {{ $invBal === 0 ? 'status-pill--final' : ($invOverdue ? 'status-pill--danger' : '') }}">
                                        {{ $invBal === 0 ? 'Tagihan Lunas' : ($invOverdue ? 'Jatuh tempo · sisa Rp'.number_format($invBal, 0, ',', '.') : 'Belum lunas · Rp'.number_format($invBal, 0, ',', '.')) }}
                                    </span>
                                </a>
                                @if ($order->demoCash && $order->demoCash->payment_id === null)
                                    <span class="status-pill">Setoran tunai Rp{{ number_format($order->demoCash->amount, 0, ',', '.') }} menunggu</span>
                                @endif
                            </p>
                        @elseif ($isDemo && $order->demoCash && $order->demoCash->payment_id === null)
                            <p class="ledger-pill-row">
                                @if ($isAdmin)
                                    <a href="{{ route('catering.panel.orders.demo-invoice', $order) }}">
                                        <span class="status-pill">Tunai diterima Rp{{ number_format($order->demoCash->amount, 0, ',', '.') }} · tagihan belum terbit</span>
                                    </a>
                                @else
                                    <span class="status-pill">Tunai diterima Rp{{ number_format($order->demoCash->amount, 0, ',', '.') }} · tagihan belum terbit</span>
                                @endif
                            </p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($orders->isEmpty())
            <p>Belum ada pesanan pada halaman ini.</p>
        @endif
        @if ($orders->hasPages())
            <nav class="pagination" aria-label="Halaman daftar pesanan">
                @if ($orders->previousPageUrl())
                    <a href="{{ $orders->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                <span>Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>
                @if ($orders->nextPageUrl())
                    <a href="{{ $orders->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
