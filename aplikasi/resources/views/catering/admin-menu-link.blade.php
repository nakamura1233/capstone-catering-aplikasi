<a class="admin-menu-link" href="{{ $url }}" @if ($primary ?? false) data-primary @endif>
    <svg class="admin-menu-icon" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="{{ $icon }}"/>
    </svg>
    <span><strong>{{ $title }}</strong><small>{{ $description }}</small></span>
</a>
