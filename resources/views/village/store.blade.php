{{-- Füllstand des Lagers. game.js zählt die Balken weiter. Braucht $village, $resources und $capacity. --}}
@use(App\Enums\Building)
@use(App\Support\Format)
@php
    $building = Building::Storage;
    $level = $village->level($building);
    $stage = max(1, (int) ceil(3 * $level / $building->maxLevel()));
@endphp
<div class="store">
    <a class="store-head" href="{{ route('village.building', [$village->id, $building]) }}">
        <svg class="portrait" viewBox="-75 -85 150 110" aria-hidden="true">@include('village.art')</svg>
        <span>{{ $building->label() }}, Stufe {{ $level }}<strong>{{ Format::number($capacity) }}</strong><small>Platz je Rohstoff</small></span>
    </a>
    <ul>
        @foreach ($resources as $resource)
            <li data-resource data-milli="{{ $resource['milli'] }}" data-per-hour="{{ $resource['perHour'] }}" data-capacity="{{ $capacity }}">
                <img src="/img/{{ $resource['key'] }}.svg" alt="{{ $resource['label'] }}" width="24" height="24">
                <progress max="{{ $capacity }}" value="{{ intdiv($resource['milli'], 1000) }}" aria-label="{{ $resource['label'] }}: Füllstand des Lagers"></progress>
                <span data-share>{{ $capacity > 0 ? min(100, intdiv(intdiv($resource['milli'], 1000) * 100, $capacity)) : 0 }} %</span>
            </li>
        @endforeach
    </ul>
</div>
