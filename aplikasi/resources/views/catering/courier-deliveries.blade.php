<section class="panel-block" aria-labelledby="courier-deliveries">
    <h2 id="courier-deliveries">Kiriman saya</h2>
    <p>Periksa jumlah yang benar-benar sampai. Angka awal mengikuti jumlah dibawa; ubah jika berbeda. Tombol selesai hanya berlaku untuk tujuan itu.</p>
    @if (session('delivery_notice'))
        <p class="notice kitchen-notice-ok" role="status">{{ session('delivery_notice') }}</p>
    @endif
    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if ($deliveries->isEmpty())
        <div class="courier-empty">
            <p><strong>Tidak ada kiriman yang ditugaskan pada halaman ini.</strong></p>
            <p class="muted">Kiriman akan muncul otomatis di sini setelah Admin menerbitkan rekap, menandai pesanan berangkat, lalu memilih namamu pada bagian <strong>Tugaskan Pengantar</strong>.</p>
            <p style="margin:0;"><a class="kitchen-button" href="{{ route('catering.panel') }}">Cek ulang tugas kiriman</a></p>
        </div>
    @else
        <ul class="courier-cards">
            @foreach ($deliveries as $delivery)
                <li @class(['courier-card', 'courier-card--done' => $delivery->receipt !== null])>
                    <div class="courier-card-head">
                        <div>
                            <span @class(['status-pill', 'status-pill--final' => $delivery->receipt !== null])>{{ $delivery->progressLabel() }}</span>
                            <h3>{{ $delivery->order->mandor->name }}</h3>
                            <p>Pesanan #{{ $delivery->order->id }}</p>
                            <p class="muted" style="margin:0;">{{ $delivery->order->service_date->format('d/m/Y') }} · {{ ucfirst($delivery->order->meal_session) }}</p>
                        </div>
                        <p class="courier-qty-pill">Acuan: <strong>{{ $delivery->reference_portions }} porsi</strong> · Dibawa: <strong>{{ $delivery->carried_portions }} porsi</strong></p>
                    </div>

                    @include('catering.dispatch-package-lines', ['dispatchPackages' => $delivery->package_snapshot, 'arrivedPackages' => $delivery->receipt?->received_packages])

                    @if ($delivery->receipt)
                        <div class="courier-receipt-summary">
                            <p style="margin:0;"><strong>Sampai: {{ $delivery->receipt->received_portions }} porsi.</strong></p>
                            @if ($delivery->receipt->discrepancy_note !== null)
                                <p style="margin:.3rem 0 0;">Catatan: {{ $delivery->receipt->discrepancy_note }}</p>
                            @endif
                        </div>
                        @if (app()->environment(['local', 'testing']) && $delivery->receipt->received_packages !== null)
                            @include('catering.courier-demo-cash', ['cash' => $delivery->order->demoCash])
                        @endif
                    @else
                        @include('catering.destination-summary', ['destinationOrder' => $delivery->order])
                        <form class="courier-form" method="post" enctype="multipart/form-data" action="{{ route('catering.panel.delivery.complete', $delivery) }}" data-courier-receipt="{{ $delivery->reference_portions }}">
                            @csrf
                            {{-- Penanda ini hanya untuk mengembalikan isian ke formulir tujuan yang benar. --}}
                            <input type="hidden" name="receipt_form" value="{{ $delivery->id }}">
                            @php($restore = old('receipt_form') === (string) $delivery->id)
                            @forelse ($delivery->package_snapshot ?? [] as $package)
                                @php($quantity = $restore ? old('received_packages.'.$package['package_id'], $package['carried_portions']) : $package['carried_portions'])
                                <label for="received-package-{{ $delivery->id }}-{{ $package['package_id'] }}">{{ $package['name'] }} yang sampai</label>
                                <input id="received-package-{{ $delivery->id }}-{{ $package['package_id'] }}" name="received_packages[{{ $package['package_id'] }}]" value="{{ is_scalar($quantity) ? $quantity : '' }}" type="number" inputmode="numeric" min="0" max="{{ $package['carried_portions'] }}" step="1" data-reference="{{ $package['portions'] }}" required>
                            @empty
                                @php($quantity = $restore ? old('received_portions') : $delivery->carried_portions)
                                <label for="received-portions-{{ $delivery->id }}">Jumlah yang sampai di tujuan ini</label>
                                <input id="received-portions-{{ $delivery->id }}" name="received_portions" value="{{ is_scalar($quantity) ? $quantity : '' }}" type="number" inputmode="numeric" min="1" max="{{ $delivery->carried_portions }}" step="1" data-reference="{{ $delivery->reference_portions }}" required>
                            @endforelse
                            <div data-discrepancy-fields>
                                <label for="discrepancy-note-{{ $delivery->id }}">Catatan jika jumlah berbeda</label>
                                <textarea id="discrepancy-note-{{ $delivery->id }}" name="discrepancy_note" rows="2" maxlength="300" aria-describedby="discrepancy-help-{{ $delivery->id }}">{{ old('receipt_form') === (string) $delivery->id && is_string(old('discrepancy_note')) ? old('discrepancy_note') : '' }}</textarea>
                                <p id="discrepancy-help-{{ $delivery->id }}" class="muted">Tulis yang diketahui saja, misalnya “9 porsi diserahkan”.</p>
                            </div>
                            @if ($delivery->package_snapshot !== null)
                                @include('catering.delivery-photo-field', ['photoInputId' => 'foto-awal-'.$delivery->id, 'photoLabel' => 'Foto serah terima di tujuan'])
                                <button class="kitchen-cta" type="submit" aria-label="Catat paket sampai untuk {{ $delivery->order->mandor->name }}">Catat paket sampai</button>
                            @else
                                <button class="kitchen-cta" type="submit" aria-label="Selesai diantar untuk {{ $delivery->order->mandor->name }}">Selesai diantar</button>
                            @endif
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($deliveries->hasPages())
        <nav class="pagination" aria-label="Halaman kiriman">
            @if ($deliveries->previousPageUrl())
                <a href="{{ $deliveries->previousPageUrl() }}" rel="prev">Sebelumnya</a>
            @endif
            @if ($deliveries->nextPageUrl())
                <a href="{{ $deliveries->nextPageUrl() }}" rel="next">Berikutnya</a>
            @endif
        </nav>
    @endif
</section>
<script src="{{ asset('catering/courier-receipt.js') }}" defer></script>
