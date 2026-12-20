@php
    $name = old('name', $package?->name);
    $contents = old('contents', $package?->contents);
    $unitPrice = old('unit_price', $package?->unit_price);
    $mealSession = old('meal_session', $package?->meal_session ?? \App\Models\CateringDailyPackage::SESSION_ALL);
    $options = $sessionOptions ?? \App\Models\CateringDailyPackage::SESSION_OPTIONS;
@endphp
<label for="package-name">Nama paket</label>
<input id="package-name" name="name" type="text" maxlength="100" value="{{ is_string($name) ? $name : '' }}" required>
<label for="package-contents">Isi paket</label>
<textarea id="package-contents" name="contents" rows="2" maxlength="300" required>{{ is_string($contents) ? $contents : '' }}</textarea>
<label for="package-unit-price">Harga per porsi (Rp)</label>
<input id="package-unit-price" name="unit_price" type="number" inputmode="numeric" min="1" max="{{ \App\Models\CateringDailyPackage::MAX_UNIT_PRICE }}" step="1" value="{{ is_scalar($unitPrice) ? $unitPrice : '' }}" required>
<label for="package-meal-session">Berlaku untuk sesi</label>
<select id="package-meal-session" name="meal_session" required>
    @foreach ($options as $sessionKey => $sessionLabel)
        <option value="{{ $sessionKey }}" @selected($mealSession === $sessionKey)>{{ $sessionLabel }}</option>
    @endforeach
</select>
<label for="package-photo">{{ $package?->photo_path ? 'Ganti foto paket' : 'Foto paket (opsional)' }}</label>
@if ($package?->photo_path)
    @include('catering.package-photo', ['photoClass' => 'package-photo--thumb'])
    <label class="photo-remove"><input type="checkbox" name="remove_package_photo" value="1"> Hapus foto lama</label>
@endif
<input id="package-photo" name="package_photo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="package-photo-help">
<p class="muted" id="package-photo-help">Pilih foto makanan saja. JPG, PNG, atau WebP (maks. 2 MB).</p>
