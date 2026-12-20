@if ($dispatchPackages !== null)
    <ul class="history">
        @foreach ($dispatchPackages as $package)
            <li><strong>{{ $package['name'] }}: {{ $package['portions'] }} acuan · {{ $package['carried_portions'] }} dibawa{{ isset($arrivedPackages[$package['package_id']]) ? ' · '.$arrivedPackages[$package['package_id']].' sampai' : '' }}</strong><br>{{ $package['contents'] }}</li>
        @endforeach
    </ul>
@endif
