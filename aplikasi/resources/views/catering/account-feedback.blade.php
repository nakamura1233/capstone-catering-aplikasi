@if (session('account_notice'))
    <p class="notice" role="status">{{ session('account_notice') }}</p>
@endif
@if ($errors->any())
    <ul class="errors" role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
