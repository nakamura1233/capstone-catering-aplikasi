@if ($lines !== [])
    <ul class="history">
        @foreach ($lines as $line)
            <li><strong>{{ $line['name'] }}: {{ $line['portions'] }} porsi</strong><br>{{ $line['contents'] }}</li>
        @endforeach
    </ul>
@endif
