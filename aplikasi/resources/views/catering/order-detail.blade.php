@extends('catering.layout')

@section('title', 'Detail pesanan')
@section('main-class', 'wide')

@section('content')
    <p><a href="{{ route('catering.panel') }}">Kembali ke daftar pesanan</a></p>
    <h1>Detail pesanan</h1>
    <p>Pesanan #{{ $order->id }} · {{ $order->mandor->name }} · {{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }}</p>
    @if ($isFinal)
        <p>Jumlah final: <strong>{{ $order->portions }} porsi</strong> · versi {{ $order->final_version }}</p>
    @else
        <p>Jumlah diajukan: <strong>{{ $order->portions }} porsi</strong> · belum final</p>
    @endif
    @if ($order->packageLines->isNotEmpty())
        <section class="panel-block" aria-labelledby="ordered-packages-title">
            <h2 id="ordered-packages-title">Rincian paket yang dipesan</h2>
            <ul class="history">
                @foreach ($order->packageLines as $line)
                    <li>
                        @if ($line->photo_path !== null)
                            <img class="package-photo package-photo--thumb" src="{{ route('catering.panel.orders.package-line-photo', [$order, $line]) }}" alt="Foto {{ $line->name }}" loading="lazy">
                        @endif
                        <strong>{{ $line->name }}</strong> · {{ $line->portions }} porsi<br>{{ $line->contents }} · Rp{{ number_format($line->unit_price, 0, ',', '.') }} per porsi
                    </li>
                @endforeach
            </ul>
            <p><strong>Perkiraan berdasarkan pesanan: Rp{{ number_format($order->packageLines->sum(fn ($line) => $line->subtotal()), 0, ',', '.') }}</strong></p>
            <p class="muted">Isi dan harga mengikuti saat diajukan. Ini bukan tagihan.</p>
        </section>
    @endif
    @if ($hasDeparted)
        <p class="notice">Kiriman sudah berangkat. Tambahan tidak dapat mengubah jumlah final.</p>
    @endif

    @if (session('dispatch_notice'))
        <p class="notice" role="status">{{ session('dispatch_notice') }}</p>
    @endif
    @if (session('delivery_notice'))
        <p class="notice" role="status">{{ session('delivery_notice') }}</p>
    @endif
    @if (session('addition_notice'))
        <p class="notice" role="status">{{ session('addition_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if ($isOwner || ($canManageDispatch && auth('web')->user()->catering_active))
        <section class="panel-block" aria-labelledby="destination-title">
            <h2 id="destination-title">Tujuan pengantaran</h2>
            @if (session('destination_notice'))
                <p class="notice" role="status">{{ session('destination_notice') }}</p>
            @endif
            @include('catering.destination-summary', ['destinationOrder' => $order])
            @can('editDestination', $order)
                @unless ($hasDeparted)
                    <details @if ($errors->hasAny(['delivery_address', 'delivery_map_url', 'delivery_phone'])) open @endif>
                        <summary>{{ $order->hasDeliveryDestination() ? 'Ubah tujuan pengantaran' : 'Lengkapi tujuan pengantaran' }}</summary>
                        <form method="post" action="{{ route('catering.panel.orders.destination', $order) }}">
                            @csrf
                            @method('PATCH')
                            @include('catering.destination-fields', ['destinationOrder' => $order])
                            <button type="submit">Simpan tujuan</button>
                        </form>
                    </details>
                @endunless
            @endcan
        </section>
    @endif

    @if ($dispatchRecord || $canPrepareDispatch)
        <section class="panel-block" aria-labelledby="dispatch-title">
            <h2 id="dispatch-title">Pengantaran</h2>
            @if ($dispatchRecord)
                <p><strong>{{ $dispatchRecord->progressLabel(includeRecipientDiscrepancy: $canReviewDelivery) }}</strong></p>
                <p>Berangkat {{ $order->dispatched_at->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
                <p>Acuan: {{ $dispatchRecord->reference_portions }} porsi · versi pesanan {{ $dispatchRecord->reference_version }} · rekap terbitan {{ $dispatchRecord->publication->version }}.</p>
                <p>Dibawa: {{ $dispatchRecord->carried_portions }} porsi.</p>
                @include('catering.dispatch-package-lines', ['dispatchPackages' => $dispatchRecord->package_snapshot, 'arrivedPackages' => $dispatchRecord->receipt?->received_packages])
                @if ($dispatchRecord->receipt)
                    <p>Sampai: {{ $dispatchRecord->receipt->received_portions }} porsi (dicatat Pengantar pada {{ $dispatchRecord->receipt->recorded_at->format('d/m/Y H:i') }} {{ config('app.timezone') }}).</p>
                @endif
                @if ($canManageDispatch)
                    @if ($dispatchRecord->courier)
                        <p>Pengantar: {{ $dispatchRecord->courier->name }}.</p>
                    @elseif ($couriers->isEmpty())
                        <p>Belum ada Pengantar aktif. Buat akun lewat <a href="{{ route('catering.panel.accounts') }}">Kelola akun</a>.</p>
                    @else
                        <form method="post" action="{{ route('catering.panel.orders.courier', $order) }}">
                            @csrf
                            <label for="courier-id">Pilih Pengantar</label>
                            <select id="courier-id" name="courier_id" required>
                                <option value="">Pilih akun aktif</option>
                                @foreach ($couriers as $courier)
                                    <option value="{{ $courier->id }}">{{ $courier->name }} · {{ $courier->email ?? $courier->phone ?? 'Tanpa kontak' }}</option>
                                @endforeach
                            </select>
                            <button type="submit">Tugaskan Pengantar</button>
                        </form>
                    @endif
                @endif
            @elseif ($dispatchPublication && ! $order->hasDeliveryDestination())
                <p class="notice">Minta Mandor melengkapi tujuan pengantaran (alamat atau patokan, pin Google Maps, dan nomor HP penerima) sebelum mencatat keberangkatan.</p>
            @elseif ($dispatchPublication)
                @php($kitchenProgress = $dispatchPublication->kitchenProgress)
                @if ($kitchenProgress?->status === 'ready')
                    <p class="notice kitchen-notice-ok"><strong>Dapur sudah menandai Siap diantar</strong> pada {{ $kitchenProgress->ready_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB ({{ $kitchenProgress->completer?->name ?? $kitchenProgress->starter->name }}).</p>
                @elseif ($kitchenProgress?->status === 'cooking')
                    <p class="notice"><strong>Perhatian:</strong> Status Dapur masih <strong>Sedang dimasak</strong> (mulai {{ $kitchenProgress->started_at->setTimezone('Asia/Jakarta')->format('H:i') }} WIB). Pastikan seluruh bungkus sudah selesai dikemas sebelum memberangkatkan kiriman.</p>
                @else
                    <p class="notice"><strong>Perhatian:</strong> Dapur belum mengonfirmasi <strong>Mulai Masak</strong> maupun <strong>Siap Antar</strong> untuk Rekap Terbitan {{ $dispatchPublication->version }}. Pastikan paket benar-benar sudah siap sebelum memberangkatkan.</p>
                @endif
                <p>Acuan keberangkatan: {{ $order->portions }} porsi · versi pesanan {{ $order->final_version }} · rekap terbitan {{ $dispatchPublication->version }}.</p>
                <p>Isi jumlah yang benar-benar dibawa untuk pesanan ini. Setelah berangkat, tambahan tidak bisa mengubah acuan.</p>
                <form method="post" action="{{ route('catering.panel.orders.dispatch', $order) }}">
                    @csrf
                    <input type="hidden" name="reference_version" value="{{ $order->final_version }}">
                    @forelse ($order->packageLines as $line)
                        @php($carried = old('carried_packages.'.$line->package_id, $line->portions))
                        <label for="carried-package-{{ $line->package_id }}">{{ $line->name }} yang dibawa (acuan {{ $line->portions }})</label>
                        <input id="carried-package-{{ $line->package_id }}" type="number" name="carried_packages[{{ $line->package_id }}]" min="0" max="{{ $line->portions }}" step="1" inputmode="numeric" value="{{ is_scalar($carried) ? $carried : '' }}" required>
                    @empty
                        <label for="carried-portions">Porsi yang dibawa</label>
                        <input id="carried-portions" type="number" name="carried_portions" min="1" max="{{ \App\Models\CateringOrder::MAX_PORTIONS }}" step="1" inputmode="numeric" value="{{ is_scalar(old('carried_portions', $order->portions)) ? old('carried_portions', $order->portions) : '' }}" required>
                    @endforelse
                    @if ($couriers->isNotEmpty())
                        <label for="dispatch-courier-id">Tugaskan Pengantar langsung (opsional)</label>
                        <select id="dispatch-courier-id" name="courier_id">
                            <option value="">Tugaskan nanti setelah berangkat</option>
                            @foreach ($couriers as $courier)
                                <option value="{{ $courier->id }}" @selected((string) old('courier_id') === (string) $courier->id)>{{ $courier->name }} · {{ $courier->email ?? $courier->phone ?? 'Tanpa kontak' }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button type="submit">Tandai sedang diantar</button>
                </form>
            @else
                <p>Belum ada rekap terbitan yang memuat versi final pesanan ini. <a href="{{ route('catering.panel.recap', ['service_date' => $order->service_date->toDateString(), 'meal_session' => $order->meal_session]) }}">Buka rekap sesi</a>.</p>
            @endif
        </section>
    @endif

    @if ($canReviewDelivery && $dispatchRecord?->receipt)
        @if ($dispatchRecord->receipt->received_packages === null)
            @include('catering.recipient-confirmation')
        @else
            @include('catering.delivery-photo-links', ['receipt' => $dispatchRecord->receipt])
            <p><a href="{{ route('catering.panel.orders.package-acceptance', $order) }}">Catat bukti penerimaan paket</a></p>
        @endif
        @include('catering.delivery-review')
        <p><a href="{{ route('catering.panel.orders.billing-preview', $order) }}">{{ $dispatchRecord->receipt->received_packages !== null ? 'Buka simulasi nilai paket' : 'Buka pratinjau draf tagihan' }}</a></p>
    @endif

    @if (app()->environment(['local', 'testing']) && $order->packageLines->isNotEmpty() && (($canReviewDelivery && $dispatchRecord?->receipt) || ($isOwner && $order->demoInvoice()->exists())))
        <p><a href="{{ route('catering.panel.orders.demo-invoice', $order) }}">Buka tagihan demo</a></p>
    @endif

    @if ($canRequest)
        <section class="panel-block" aria-labelledby="new-addition">
            <h2 id="new-addition">Ajukan tambahan</h2>
            <p>Masukkan jumlah porsi tambahan, bukan jumlah total yang baru.</p>
            <form method="post" action="{{ route('catering.panel.additions.store', $order) }}">
                @csrf
                <label for="additional_portions">Jumlah tambahan</label>
                <input id="additional_portions" name="additional_portions" type="number" inputmode="numeric" min="1" step="1" value="{{ is_scalar(old('additional_portions')) ? old('additional_portions') : '' }}" required>
                <label for="request-reason">Alasan tambahan</label>
                <textarea id="request-reason" name="reason" rows="3" maxlength="500" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                <button type="submit">Kirim tambahan</button>
            </form>
        </section>
    @elseif ($isOwner && $isFinal && ! $hasDeparted && $hasPending)
        <p class="muted">Masih ada tambahan yang menunggu keputusan Admin.</p>
    @elseif ($isOwner && $isFinal && ! $hasDeparted && $order->packageLines->isEmpty() && ! $beforeAdditionCutoff)
        <p class="notice">Batas tambahan sesi {{ ucfirst($order->meal_session) }} sudah lewat ({{ $additionCutoffLabel }}). Jumlah final tidak dapat ditambah lagi.</p>
    @endif

    <section class="panel-block" aria-labelledby="addition-history">
        <h2 id="addition-history">Riwayat tambahan</h2>
        @if ($additions->isEmpty())
            <p>Belum ada tambahan yang tercatat pada halaman ini.</p>
        @else
            <ol class="history">
                @foreach ($additions as $addition)
                    @if ($addition->status === 'applied')
                        <li>
                            <p><strong>{{ $addition->base_portions }} + {{ $addition->additional_portions }} = {{ $addition->result_portions }} porsi</strong></p>
                            <p>Tambahan paket langsung oleh Mandor · {{ $addition->created_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
                        </li>
                        @continue
                    @endif
                    <li>
                        <p><strong>+{{ $addition->additional_portions }} porsi</strong> dari {{ $addition->base_portions }} porsi · versi {{ $addition->base_version }}</p>
                        <p>Alasan Mandor: {{ $addition->request_reason }}</p>
                        @if ($addition->status === 'pending')
                            <p><strong>Menunggu keputusan</strong></p>
                            @if ($canDecide && $isFinal)
                                @if (! $hasDeparted && ! $beforeAdditionCutoff)
                                    <p class="muted">Batas tambahan sesi {{ ucfirst($order->meal_session) }} sudah lewat ({{ $additionCutoffLabel }}). Tambahan hanya dapat ditolak.</p>
                                @endif
                                <form method="post" action="{{ route('catering.panel.additions.decide', [$order, $addition]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <label for="decision-reason-{{ $addition->id }}">Alasan keputusan</label>
                                    <textarea id="decision-reason-{{ $addition->id }}" name="reason" rows="3" maxlength="500" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                                    <div class="actions">
                                        @if (! $hasDeparted && $beforeAdditionCutoff)
                                            <button type="submit" name="decision" value="approve">Setujui tambahan</button>
                                        @endif
                                        <button class="secondary" type="submit" name="decision" value="reject">Tolak tambahan</button>
                                    </div>
                                </form>
                            @endif
                        @else
                            <p><strong>{{ $addition->status === 'approved' ? 'Disetujui' : 'Ditolak' }}</strong> · hasil {{ $addition->result_portions }} porsi · versi {{ $addition->result_version }}</p>
                            <p>Alasan Admin: {{ $addition->decision_reason }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if ($additions->hasPages())
            <nav class="pagination" aria-label="Halaman riwayat tambahan">
                @if ($additions->previousPageUrl())
                    <a href="{{ $additions->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                <span>Halaman {{ $additions->currentPage() }} dari {{ $additions->lastPage() }}</span>
                @if ($additions->nextPageUrl())
                    <a href="{{ $additions->nextPageUrl() }}" rel="next">Berikutnya</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
