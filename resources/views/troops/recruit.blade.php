{{-- Einheiten mit Kosten und Ausbilden-Knopf. game.js rechnet die Kosten auf die Anzahl hoch. Braucht $village und $rows. --}}
@use(App\Enums\Resource)
@use(App\Support\Format)
@error('amount') <p class="error">{{ $message }}</p> @enderror
<ul class="buildings">
    @foreach ($rows as $row)
        @php($unit = $row['unit'])
        <li class="recruit">
            <svg class="portrait unit-art" viewBox="-38 -72 76 82" aria-hidden="true">@include('village.troop-art')</svg>
            <div>
                <div class="building-head"><strong>{{ $unit->label() }}</strong></div>
                <p>Angriff {{ $unit->stat('attack') }} · Verteidigung {{ $unit->stat('defense') }} · Tragkraft {{ $unit->stat('carry') }}</p>
                <div class="upgrade" data-costs>
                    <p class="cost-count">Kosten für <span data-count>1</span>:</p>
                    <ul class="cost">
                        @foreach (Resource::cases() as $resource)
                            <li><img src="/img/{{ $resource->value }}.svg" alt="{{ $resource->label() }}" width="18" height="18"><span data-each="{{ $row['cost'][$resource->value] }}">{{ Format::number($row['cost'][$resource->value]) }}</span></li>
                        @endforeach
                        <li><img src="/img/farmer.svg" alt="Bevölkerung" width="20" height="20"><span data-each="{{ $unit->population() }}">{{ Format::number($unit->population()) }}</span></li>
                        <li><img src="/img/time.svg" alt="Ausbildungszeit" width="18" height="18"><span data-each-ms="{{ $row['duration'] }}">{{ Format::duration($row['duration']) }}</span></li>
                    </ul>
                    @if ($row['obstacle'])
                        <p class="obstacle">{{ $row['obstacle'] }}</p>
                    @elseif ($row['max'] < 1)
                        <p class="obstacle">Zu wenig Rohstoffe oder Platz.</p>
                    @else
                        <form class="amount-form" method="post" action="{{ route('troops.recruit', $village->id) }}">
                            @csrf
                            <input type="hidden" name="unit" value="{{ $unit->value }}">
                            <input class="amount" name="amount" type="number" inputmode="numeric" min="1" max="{{ $row['max'] }}" required autocomplete="off" aria-label="Anzahl {{ $unit->label() }}">
                            <button class="linkbutton" type="button" data-fill="{{ $row['max'] }}">max. {{ Format::number($row['max']) }}</button>
                            <button class="button" type="submit">Ausbilden</button>
                        </form>
                    @endif
                </div>
            </div>
        </li>
    @endforeach
</ul>
