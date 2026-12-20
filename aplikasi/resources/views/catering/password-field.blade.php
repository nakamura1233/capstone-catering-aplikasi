@pushOnce('catering-scripts')
    <script src="{{ asset('catering/password-visibility.js') }}" defer></script>
@endPushOnce

<label for="{{ $fieldId }}">{{ $label }}</label>
<div class="password-field">
    <input id="{{ $fieldId }}" name="{{ $fieldName }}" type="password" autocomplete="{{ $autocomplete }}"
        @isset($minimum) minlength="{{ $minimum }}" @endisset maxlength="{{ $maximum }}" required>
    <button type="button" class="secondary" data-password-toggle aria-controls="{{ $fieldId }}"
        data-password-label="{{ $visibilityLabel ?? 'kata sandi' }}"
        aria-label="Lihat {{ $visibilityLabel ?? 'kata sandi' }}" hidden>Lihat</button>
</div>
