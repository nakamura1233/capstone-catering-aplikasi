@extends('catering.layout')

@section('title', $admin ? 'Daftar tagihan & piutang' : 'Tagihan & sisa utang saya')
@section('main-class', 'wide')

@section('content')
    <p>
        <a href="{{ route('catering.panel') }}">Kembali ke panel {{ $admin ? 'Admin' : 'Mandor' }}</a>
        @if ($admin && \App\Domain\Orders\CateringCreditReview::enabled())
            · <a href="{{ route('catering.panel.credit-review') }}">Tinjauan tunggakan</a>
        @endif
    </p>
    <h1>{{ $admin ? 'Daftar tagihan & piutang' : 'Tagihan & sisa utang saya' }}</h1>
    <p class="notice"><strong>DEMO — simulasi pencatatan piutang</strong>. Pembayaran dicatat Admin per tagihan terbit; uang tunai di Pengantar baru mengurangi sisa setelah Admin konfirmasi setoran.</p>

    <div class="ledger-stats" aria-label="Ringkasan piutang">
        <div class="ledger-stat {{ $summary['totalOutstanding'] > 0 ? 'ledger-stat--warn' : 'ledger-stat--ok' }}">
            <span class="ledger-stat-label">{{ $admin ? 'Total piutang belum lunas' : 'Total sisa utang saya' }}</span>
            <strong class="ledger-stat-val">Rp{{ number_format($summary['totalOutstanding'], 0, ',', '.') }}</strong>
        </div>
        <div class="ledger-stat">
            <span class="ledger-stat-label">Tagihan belum lunas</span>
            <strong class="ledger-stat-val">{{ $summary['unpaidCount'] }} tagihan</strong>
        </div>
        <div class="ledger-stat {{ $summary['overdueCount'] > 0 ? 'ledger-stat--danger' : '' }}">
            <span class="ledger-stat-label">Lewat jatuh tempo</span>
            <strong class="ledger-stat-val">{{ $summary['overdueCount'] }} tagihan</strong>
        </div>
        @if ($admin)
            <div class="ledger-stat {{ $summary['pendingCashCount'] > 0 ? 'ledger-stat--warn' : '' }}">
                <span class="ledger-stat-label">Setoran tunai menunggu</span>
                <strong class="ledger-stat-val">{{ $summary['pendingCashCount'] }} · Rp{{ number_format($summary['pendingCashAmount'], 0, ',', '.') }}</strong>
            </div>
        @else
            <div class="ledger-stat ledger-stat--ok">
                <span class="ledger-stat-label">Sudah lunas</span>
                <strong class="ledger-stat-val">{{ $summary['paidCount'] }} tagihan</strong>
            </div>
        @endif
    </div>

    @if ($admin && count($mandorDebts) > 0)
        <section class="panel-block" aria-labelledby="debt-by-mandor">
            <h2 id="debt-by-mandor">Ringkasan sisa utang per Mandor</h2>
            <ul class="ledger-mandor-grid">
                @foreach ($mandorDebts as $row)
                    <li class="ledger-mandor-card">
                        <h3>{{ $row['name'] }}</h3>
                        <p><strong>Sisa utang: Rp{{ number_format($row['outstanding'], 0, ',', '.') }}</strong> ({{ $row['unpaid_count'] }} tagihan)</p>
                        @if ($row['overdue_count'] > 0)
                            <p><span class="status-pill status-pill--danger">{{ $row['overdue_count'] }} lewat jatuh tempo</span></p>
                        @endif
                        @if ($row['pending_cash'] > 0)
                            <p class="muted">Tunai di Pengantar menunggu konfirmasi: Rp{{ number_format($row['pending_cash'], 0, ',', '.') }}</p>
                        @endif
                        @if ($row['held'])
                            <p><span class="status-pill status-pill--danger">Izin pesan ditahan</span></p>
                        @endif
                        <p><a href="{{ route('catering.panel.demo-invoices', ['mandor' => $row['id'], 'status' => $row['unpaid_count'] > 0 ? 'belum-lunas' : 'menunggu-setoran']) }}">Lihat tagihan Mandor ini →</a></p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="panel-block" aria-labelledby="invoice-list-heading">
        <h2 id="invoice-list-heading">
            Daftar tagihan terbit
            @if ($selectedMandor)
                · {{ $selectedMandor->name }}
            @endif
        </h2>

        <div class="recap-filters" aria-label="Filter status tagihan">
            <div class="recap-filter-group">
                <p>Status tagihan</p>
                @php($qBase = $mandorId !== null ? ['mandor' => $mandorId] : [])
                <a href="{{ route('catering.panel.demo-invoices', $qBase + ['status' => 'semua']) }}" @if ($status === 'semua') aria-current="true" @endif>Semua ({{ $summary['totalCount'] }})</a>
                <a href="{{ route('catering.panel.demo-invoices', $qBase + ['status' => 'belum-lunas']) }}" @if ($status === 'belum-lunas') aria-current="true" @endif>Belum lunas ({{ $summary['unpaidCount'] }})</a>
                <a href="{{ route('catering.panel.demo-invoices', $qBase + ['status' => 'jatuh-tempo']) }}" @if ($status === 'jatuh-tempo') aria-current="true" @endif>Lewat jatuh tempo ({{ $summary['overdueCount'] }})</a>
                @if ($admin)
                    <a href="{{ route('catering.panel.demo-invoices', $qBase + ['status' => 'menunggu-setoran']) }}" @if ($status === 'menunggu-setoran') aria-current="true" @endif>Menunggu setoran ({{ $summary['pendingCashCount'] }})</a>
                @endif
                <a href="{{ route('catering.panel.demo-invoices', $qBase + ['status' => 'lunas']) }}" @if ($status === 'lunas') aria-current="true" @endif>Lunas ({{ $summary['paidCount'] }})</a>
                @if ($selectedMandor)
                    <a href="{{ route('catering.panel.demo-invoices', ['status' => $status]) }}">Tampilkan semua Mandor</a>
                @endif
            </div>
        </div>

        @if ($uninvoicedCash->isNotEmpty())
            <ul class="ledger-cards" aria-label="Catatan tunai Pengantar sebelum tagihan terbit">
                @foreach ($uninvoicedCash as $cash)
                    @php($order = $cash->order)
                    <li class="ledger-card">
                        <div class="ledger-card-head">
                            <div>
                                <h3>Pesanan #{{ $cash->order_id }}{{ $admin && $order?->mandor ? ' · '.$order->mandor->name : '' }}</h3>
                                @if ($order)
                                    <p class="muted">Layanan {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }} · {{ $order->portions }} porsi</p>
                                @endif
                            </div>
                            <div class="ledger-pill-row">
                                <span class="status-pill">Tunai diterima · tagihan belum terbit</span>
                            </div>
                        </div>

                        <div class="ledger-card-meta">
                            <span>Tunai di Pengantar: <strong>Rp{{ number_format($cash->amount, 0, ',', '.') }}</strong></span>
                            @if ($admin && $cash->courier)
                                <span>Pengantar: <strong>{{ $cash->courier->name }}</strong></span>
                            @endif
                            <span>Dicatat: <strong>{{ $cash->collected_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</strong></span>
                        </div>
                        <p class="muted">Saldo belum terpotong. {{ $admin ? 'Terbitkan tagihan demo terlebih dahulu sebelum mengonfirmasi setoran Pengantar.' : 'Menunggu Admin menerbitkan tagihan dan mengonfirmasi setoran.' }}</p>

                        @if ($order)
                            <div class="ledger-card-actions">
                                @if ($admin)
                                    <a class="kitchen-button" href="{{ route('catering.panel.orders.demo-invoice', $order) }}">Periksa &amp; terbitkan tagihan →</a>
                                @endif
                                <a href="{{ route('catering.panel.orders.show', $order) }}">Buka detail pesanan</a>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($invoices->isEmpty() && $uninvoicedCash->isEmpty())
            <p class="muted">Belum ada tagihan pada filter ini.</p>
        @elseif ($invoices->isNotEmpty())
            <ul class="ledger-cards">
                @foreach ($invoices as $invoice)
                    @php($order = $invoice->order)
                    @php($paid = (int) ($invoice->payments_sum_amount ?? 0))
                    @php($bal = max(0, $invoice->total - $paid))
                    @php($isOverdue = $bal > 0 && $invoice->due_on !== null && $invoice->due_on->lt($today))
                    @php($cash = $order?->demoCash)
                    @php($hasPendingCash = $cash !== null && $cash->payment_id === null)
                    <li class="ledger-card {{ $bal === 0 ? 'ledger-card--paid' : ($isOverdue ? 'ledger-card--overdue' : '') }}">
                        <div class="ledger-card-head">
                            <div>
                                <h3>DEMO-{{ str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT) }}{{ $admin && $order?->mandor ? ' · '.$order->mandor->name : '' }}</h3>
                                @if ($order)
                                    <p class="muted">Layanan {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }} · {{ $order->portions }} porsi</p>
                                @endif
                            </div>
                            <div class="ledger-pill-row">
                                @if ($bal === 0)
                                    <span class="status-pill status-pill--final">Lunas</span>
                                @elseif ($isOverdue)
                                    <span class="status-pill status-pill--danger">Lewat jatuh tempo</span>
                                @else
                                    <span class="status-pill">Belum lunas</span>
                                @endif
                                @if ($hasPendingCash)
                                    <span class="status-pill">Menunggu setoran Rp{{ number_format($cash->amount, 0, ',', '.') }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="ledger-card-meta">
                            <span>Total: <strong>Rp{{ number_format($invoice->total, 0, ',', '.') }}</strong></span>
                            <span>Terbayar: <strong>Rp{{ number_format($paid, 0, ',', '.') }}</strong></span>
                            <span>Sisa: <strong>Rp{{ number_format($bal, 0, ',', '.') }}</strong></span>
                            <span>Jatuh tempo: <strong>{{ $invoice->due_on?->format('d/m/Y') ?? 'Belum tercatat' }}</strong></span>
                        </div>

                        @if ($order)
                            <div class="ledger-card-actions">
                                <a class="kitchen-button" href="{{ route('catering.panel.orders.demo-invoice', $order) }}">
                                    {{ $admin ? ($bal > 0 || $hasPendingCash ? 'Catat bayar / Konfirmasi setoran →' : 'Lihat riwayat tagihan →') : 'Lihat rincian & riwayat bayar →' }}
                                </a>
                                <a href="{{ route('catering.panel.orders.show', $order) }}">Buka detail pesanan</a>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
