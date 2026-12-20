@if ($receipt?->photo_path || $receipt?->supplement?->photo_path)
    <ul class="history">
        @if ($receipt->photo_path)
            <li><a href="{{ route('catering.panel.delivery.photo', [$order, 'awal']) }}" target="_blank" rel="noopener">Lihat foto kiriman awal</a></li>
        @endif
        @if ($receipt->supplement?->photo_path)
            <li><a href="{{ route('catering.panel.delivery.photo', [$order, 'susulan']) }}" target="_blank" rel="noopener">Lihat foto susulan</a></li>
        @endif
    </ul>
@endif
