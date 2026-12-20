@if ($destinationOrder->delivery_address && $destinationOrder->delivery_map_url && $destinationOrder->delivery_phone)
    <div class="destination-summary">
        <p><strong>Tujuan:</strong> {{ $destinationOrder->delivery_address }}</p>
        <div class="actions">
            <a class="destination-action" href="{{ $destinationOrder->delivery_map_url }}" target="_blank" rel="noopener noreferrer">Buka peta <span aria-hidden="true">↗</span></a>
            <a class="destination-action" href="tel:+62{{ substr($destinationOrder->delivery_phone, 1) }}">Telepon penerima · {{ $destinationOrder->delivery_phone }}</a>
        </div>
    </div>
@else
    <p class="muted">Belum ada tujuan pengantaran untuk pesanan ini.</p>
@endif
