<section class="panel-block" aria-labelledby="courier-supplements">
    <h2 id="courier-supplements">Susulan yang ditugaskan</h2>
    <p>Catat selesai jika seluruh porsi susulan sudah sampai. Jika jumlahnya berbeda, hubungi Admin.</p>
    <ul class="courier-cards">
        @foreach ($supplements as $supplement)
            @php($order = $supplement->receipt->dispatch->order)
            <li class="courier-card courier-card--supplement">
                <div class="courier-card-head">
                    <div>
                        <span class="status-pill">Pengantaran susulan</span>
                        <h3>{{ $order->mandor->name }}</h3>
                        <p>Pesanan #{{ $order->id }}</p>
                        <p class="muted" style="margin:0;">{{ $order->service_date->format('d/m/Y') }} · {{ ucfirst($order->meal_session) }} · Susulan {{ $supplement->portions }} porsi.</p>
                    </div>
                </div>
                @include('catering.destination-summary', ['destinationOrder' => $order])
                @include('catering.recap-package-lines', ['lines' => $supplement->packages ?? []])
                <form class="courier-form" method="post" enctype="multipart/form-data" action="{{ route('catering.panel.delivery.supplement.complete', $supplement) }}">
                    @csrf
                    @forelse ($supplement->packages ?? [] as $package)
                        <input type="hidden" name="received_packages[{{ $package['package_id'] }}]" value="{{ $package['portions'] }}">
                    @empty
                        <input type="hidden" name="received_portions" value="{{ $supplement->portions }}">
                    @endforelse
                    @if ($supplement->packages !== null)
                        @include('catering.delivery-photo-field', ['photoInputId' => 'foto-susulan-'.$supplement->id, 'photoLabel' => 'Foto serah terima susulan'])
                    @endif
                    <button class="kitchen-cta" type="submit" aria-label="Catat susulan {{ $supplement->portions }} porsi sampai untuk {{ $order->mandor->name }}">Catat susulan sampai</button>
                </form>
            </li>
        @endforeach
    </ul>
    @if ($supplements->hasPages())
        <nav class="pagination" aria-label="Halaman susulan">
            @if ($supplements->previousPageUrl())
                <a href="{{ $supplements->previousPageUrl() }}" rel="prev">Sebelumnya</a>
            @endif
            @if ($supplements->nextPageUrl())
                <a href="{{ $supplements->nextPageUrl() }}" rel="next">Berikutnya</a>
            @endif
        </nav>
    @endif
</section>
