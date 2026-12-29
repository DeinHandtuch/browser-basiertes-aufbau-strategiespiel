{{-- Drei Speicher, die sich mit den Rohstoffen füllen. game.js zählt weiter. Braucht $village, $resources und $capacity. --}}
@use(App\Enums\Building)
@use(App\Support\Format)
<div class="store">
    <a class="store-head" href="{{ route('village.building', [$village->id, Building::Storage]) }}">
        <span>Lager, Stufe {{ $village->level(Building::Storage) }}</span>
        <small>Platz für je <strong>{{ Format::number($capacity) }}</strong></small>
    </a>
    <ul>
        @foreach ($resources as $resource)
            @php
                $amount = intdiv($resource['milli'], 1000);
                // Der Innenraum ist 44 Einheiten hoch, der Boden liegt bei 74.
                $height = $capacity > 0 ? round(44 * min(1, $amount / $capacity), 2) : 0;
            @endphp
            <li @class(['is-full' => $amount >= $capacity]) data-resource data-milli="{{ $resource['milli'] }}" data-per-hour="{{ $resource['perHour'] }}" data-capacity="{{ $capacity }}">
                <svg viewBox="0 0 80 80" aria-hidden="true">
                    <path class="store-room" d="M12 28h56v46H12z"/>
                    <rect class="store-fill {{ $resource['key'] }}" data-fill-height="44" x="12" width="56" y="{{ 74 - $height }}" height="{{ $height }}"/>
                    <path class="store-frame" d="M12 28v46h56V28M31 30v44M49 30v44"/>
                    <path class="store-roof" d="M4 30L40 5l36 25z"/>
                    <circle class="store-sign" cx="40" cy="22" r="12"/>
                    <image href="/img/{{ $resource['key'] }}.svg" x="31" y="13" width="18" height="18"/>
                </svg>
                <strong><span class="sr-only">{{ $resource['label'] }}: </span><span data-amount>{{ Format::number($amount) }}</span></strong>
                <small data-free>{{ $amount >= $capacity ? 'voll' : Format::number($capacity - $amount).' frei' }}</small>
            </li>
        @endforeach
    </ul>
</div>
