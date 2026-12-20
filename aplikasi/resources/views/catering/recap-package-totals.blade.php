@if ($slotHeading ?? false)
    <h4>Total per paket</h4>
@else
    <h3>Total per paket</h3>
@endif
@if ($packageSummary['packages'] !== [])
    @include('catering.recap-package-lines', ['lines' => $packageSummary['packages']])
@endif
@if ($packageSummary['withoutDetails'] > 0)
    <p class="notice"><strong>Tanpa rincian paket: {{ $packageSummary['withoutDetails'] }} porsi</strong>. Konfirmasi jenis paketnya secara terpisah.</p>
@endif
