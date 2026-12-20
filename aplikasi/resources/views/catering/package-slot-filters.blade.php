<div class="recap-filters package-slot-filters">
    <nav class="recap-filter-group" aria-labelledby="package-slot-session">
        <p id="package-slot-session">Sesi makan</p>
        @foreach ($mealSessions as $mealSession)
            <a data-slot-session href="{{ route($filterRoute, ['service_date' => $filterDate, 'meal_session' => $mealSession]) }}"
                @if (($selectedSlot['meal_session'] ?? null) === $mealSession) aria-current="true" @endif>{{ ucfirst($mealSession) }}</a>
        @endforeach
    </nav>
    <form method="get" class="recap-date" action="{{ route($filterRoute) }}">
        <div>
            <label for="package-slot-date">Tanggal layanan</label>
            <input id="package-slot-date" data-slot-date name="service_date" type="date" min="{{ now('Asia/Jakarta')->toDateString() }}" value="{{ $filterDate }}" aria-describedby="package-slot-help" required>
        </div>
        <input type="hidden" name="meal_session" value="{{ $filterSession }}">
        <button class="secondary" type="submit">Lihat tanggal</button>
    </form>
    <p id="package-slot-help">Jika mengganti tanggal, tekan <strong>Lihat tanggal</strong> untuk memuat paket pada tanggal baru.</p>
    <p class="notice slot-warning" data-slot-warning role="status" hidden>Tanggal baru belum diterapkan. Pilih Siang atau Sore, atau tekan Lihat tanggal sebelum melanjutkan.</p>
</div>
<script src="{{ asset('catering/package-slot.js') }}" defer></script>
