{{--
    Kosten und Bauknopf der nächsten Stufe. Braucht $row und $village.
    Mit $link statt des Knopfs ein Verweis: Gebaut wird nur im Hauptgebäude.
--}}
@use(App\Enums\Resource)
@use(App\Support\Format)
@if ($row['cost'])
    <div class="upgrade next-level">
        <ul class="cost" aria-label="Kosten für Stufe {{ $row['next'] }}">
            @foreach (Resource::cases() as $resource)
                <li><img src="/img/{{ $resource->value }}.svg" alt="{{ $resource->label() }}" width="18" height="18">{{ Format::number($row['cost'][$resource->value]) }}</li>
            @endforeach
            @if ($row['population'] > 0)
                <li><img src="/img/population.svg" alt="Bevölkerung" width="18" height="18">{{ Format::number($row['population']) }}</li>
            @endif
            <li><img src="/img/time.svg" alt="Bauzeit" width="18" height="18">{{ Format::duration($row['duration']) }}</li>
        </ul>
        @if ($row['obstacle'])
            <p class="obstacle">{{ $row['obstacle'] }}</p>
        @elseif ($link ?? false)
            <a class="button" href="{{ route('village.building', [$village->id, 'headquarters']) }}#gebaeude-{{ $row['building']->value }}">Im Hauptgebäude ausbauen</a>
        @else
            <form method="post" action="{{ route('construction.store', $village->id) }}">
                @csrf
                <input type="hidden" name="building" value="{{ $row['building']->value }}">
                <input type="hidden" name="level" value="{{ $row['next'] }}">
                @if ($row['wait'] === 0)
                    <button class="button" type="submit">Stufe {{ $row['next'] }} bauen</button>
                @elseif ($row['wait'] === null)
                    <p class="obstacle">Zu wenig Rohstoffe.</p>
                @else
                    <button class="button" type="submit" disabled data-enable-after="{{ $row['wait'] }}">Stufe {{ $row['next'] }} bauen</button>
                    <p class="obstacle">Rohstoffe reichen <span data-countdown="{{ $row['wait'] }}" data-prefix="in " data-done="jetzt">in {{ Format::duration($row['wait']) }}</span></p>
                @endif
            </form>
        @endif
    </div>
@else
    <p class="obstacle">{{ $row['obstacle'] }}</p>
@endif
