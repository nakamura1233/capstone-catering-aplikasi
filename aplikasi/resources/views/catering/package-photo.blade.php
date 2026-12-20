@if ($package?->photo_path !== null)
    <img class="package-photo {{ $photoClass ?? '' }}" src="{{ route('catering.panel.packages.photo', $package) }}"
        alt="Foto {{ $package->name }}" loading="lazy" decoding="async">
@endif
