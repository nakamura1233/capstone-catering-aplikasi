@php
    $address = old('delivery_address', ($destinationOrder ?? null)?->delivery_address);
    $mapUrl = old('delivery_map_url', ($destinationOrder ?? null)?->delivery_map_url);
    $phone = old('delivery_phone', ($destinationOrder ?? null)?->delivery_phone ?? auth('web')->user()?->phone);
@endphp
<fieldset class="destination-fields" data-serlok-picker>
    <legend>Tujuan pengantaran</legend>
    <label for="delivery-address">Alamat atau patokan</label>
    <input id="delivery-address" name="delivery_address" type="text" maxlength="250" placeholder="Contoh: Pos 2, dekat gerbang biru" value="{{ is_string($address) ? $address : '' }}" required>

    <div class="serlok-box">
        <p class="serlok-heading">Lokasi pengantaran (Serlok / Peta)</p>
        <div class="serlok-actions">
            <button type="button" class="serlok-gps-btn" data-serlok-gps>Aktifkan &amp; Ambil Lokasi Saya (GPS)</button>
            <button type="button" class="secondary serlok-map-btn" data-serlok-toggle-map aria-expanded="true">Sembunyikan / Tampilkan Peta</button>
            <a class="destination-action" data-serlok-preview href="{{ is_string($mapUrl) ? $mapUrl : '#' }}" target="_blank" rel="noopener noreferrer" hidden>Cek pin di Google Maps <span aria-hidden="true">↗</span></a>
        </div>
        <p class="serlok-status" data-serlok-status role="status" hidden></p>
        <div class="serlok-map-wrap" data-serlok-map-wrap>
            <div class="serlok-viewport" data-serlok-viewport aria-label="Peta interaktif pilih titik pengantaran">
                <div class="serlok-tiles" data-serlok-tiles></div>
                <div class="serlok-pin" data-serlok-pin hidden aria-hidden="true"></div>
                <div class="serlok-zoom">
                    <button type="button" class="secondary" data-serlok-zoom-in aria-label="Perbesar peta">+</button>
                    <button type="button" class="secondary" data-serlok-zoom-out aria-label="Perkecil peta">−</button>
                </div>
            </div>
            <p class="muted serlok-hint">Ketuk atau klik langsung titik pengantaran di peta (geser untuk pindah area), atau tekan tombol GPS di atas. Tautan Google Maps terisi otomatis.</p>
        </div>
    </div>

    <label for="delivery-map-url">Tautan Google Maps (terisi otomatis dari serlok / bisa tempel manual)</label>
    <input id="delivery-map-url" name="delivery_map_url" type="url" maxlength="2048" placeholder="Otomatis terisi dari serlok GPS / klik peta, atau tempel https://maps.app.goo.gl/…" value="{{ is_string($mapUrl) ? $mapUrl : '' }}" aria-describedby="delivery-map-help" data-serlok-url required>
    <p id="delivery-map-help" class="muted">Pengantar akan langsung diarahkan ke pin ini di Google Maps saat mengantar.</p>

    <label for="delivery-phone">Nomor HP penerima</label>
    <input id="delivery-phone" name="delivery_phone" type="tel" autocomplete="tel" maxlength="32" placeholder="08… atau +62…" value="{{ is_string($phone) ? $phone : '' }}" required>
</fieldset>
@once
    @push('catering-scripts')
        <script src="{{ asset('catering/destination-location.js') }}" defer></script>
    @endpush
@endonce
