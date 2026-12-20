<label for="{{ $photoInputId }}">{{ $photoLabel }}</label>
<input id="{{ $photoInputId }}" name="delivery_photo" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="{{ $photoInputId }}-help" required>
<p class="muted" id="{{ $photoInputId }}-help">JPG, PNG, atau WebP, maksimal 2 MB. Foto paket di tujuan, tanpa wajah atau dokumen pribadi.</p>
