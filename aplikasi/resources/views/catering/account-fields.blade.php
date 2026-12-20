<label for="name">Nama lengkap</label>
<input id="name" name="name" autocomplete="name" maxlength="120" value="{{ is_string(old('name')) ? old('name') : '' }}" required>
<label for="email">Email (misalnya Gmail)</label>
<input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="{{ is_string(old('email')) ? old('email') : '' }}" @if ($emailRequired ?? true) required @endif>
<label for="phone">Nomor HP{{ ($emailRequired ?? true) ? ' (opsional)' : '' }}</label>
<input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="32" placeholder="Contoh: 081234567890" value="{{ is_string(old('phone')) ? old('phone') : '' }}">
@php($minimum = \App\Models\User::CATERING_PASSWORD_MIN_LENGTH)
@include('catering.password-field', [
    'fieldId' => 'password', 'fieldName' => 'password', 'label' => 'Kata sandi',
    'autocomplete' => 'new-password', 'minimum' => $minimum, 'maximum' => 72,
])
@include('catering.password-field', [
    'fieldId' => 'password-confirmation', 'fieldName' => 'password_confirmation', 'label' => 'Ulangi kata sandi',
    'autocomplete' => 'new-password', 'minimum' => $minimum, 'maximum' => 72, 'visibilityLabel' => 'konfirmasi kata sandi',
])
