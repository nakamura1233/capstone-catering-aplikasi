@if ($lines !== [])
    <ul class="kitchen-menu-grid">
        @foreach ($lines as $line)
            @php($photoUrl = $summaryPhotoUrls[md5(serialize([$line['package_id'] ?? 0, $line['name'] ?? '', $line['contents'] ?? '']))] ?? null)
            <li class="kitchen-menu-card">
                <div class="kitchen-menu-media">
                    @if ($photoUrl !== null)
                        <img class="kitchen-menu-photo" src="{{ $photoUrl }}" alt="Foto {{ $line['name'] }}" loading="lazy">
                    @else
                        <div class="kitchen-menu-placeholder" aria-hidden="true">
                            <svg viewBox="0 0 64 48" width="56" height="42" fill="none">
                                <ellipse cx="32" cy="30" rx="22" ry="10" fill="#e6dec6" stroke="#8b7d5b" stroke-width="2"/>
                                <path d="M18 28c2-9 26-9 28 0" fill="#d4e3cb" stroke="#456b47" stroke-width="2"/>
                                <circle cx="32" cy="18" r="3" fill="#456b47"/>
                            </svg>
                            <span>Belum ada foto menu</span>
                        </div>
                    @endif
                    <span class="kitchen-portion-badge">{{ $line['portions'] }} porsi</span>
                </div>
                <div class="kitchen-menu-body">
                    <p class="kitchen-menu-title"><strong>{{ $line['name'] }}: {{ $line['portions'] }} porsi</strong></p>
                    <p class="kitchen-menu-contents">{{ $line['contents'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>
@endif
