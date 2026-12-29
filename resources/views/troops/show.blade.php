@use(App\Enums\Resource)
@use(App\Support\Format)
<x-layout title="Truppen" script>
    <div class="village-head">
        <h1>Truppen</h1>
        <x-village-nav :village="$village" route="troops.show"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
        <p><img class="farmer" src="/img/farmer.svg" alt="" width="22" height="22">Bevölkerung {{ Format::number($population) }} von {{ Format::number($populationCapacity) }}</p>
    </div>

    <x-resource-bar :resources="$resources" :capacity="$capacity" />

    <div class="stack">
        <x-movements :movements="$movements" :village="$village" />

        @if ($queue->isNotEmpty())
            <section class="card">
                <h2>In Ausbildung</h2>
                @foreach ($queue as $order)
                    <div class="order">
                        <div>
                            <strong>{{ $order->unit->label() }}: {{ Format::number($order->completedAt($now)) }} von {{ Format::number($order->amount) }} fertig</strong>
                            <p>Alle fertig in <span data-countdown="{{ $order->finishes_at->getTimestampMs() - $now->getTimestampMs() }}" data-done="gleich" data-reload>{{ Format::duration($order->finishes_at->getTimestampMs() - $now->getTimestampMs()) }}</span></p>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <section class="card">
            <h2>Im Dorf</h2>
            @if ($stationed['own'])
                <x-units :amounts="$stationed['own']" />
                <p class="hint">Zum Losschicken wählst du auf der <a href="{{ route('map') }}">Karte</a> ein Dorf aus.</p>
            @else
                <p class="hint">Hier stehen keine eigenen Truppen.</p>
            @endif
            @foreach (['here' => 'Unterstützung von', 'away' => 'Eigene Truppen in'] as $side => $label)
                @foreach ($stationed[$side] as $group)
                    <div class="order">
                        <div>
                            <strong>{{ $label }} <a href="{{ route('map.village', $group['village']->id) }}">{{ $group['village']->name }}</a></strong>
                            <x-units :amounts="$group['units']" />
                        </div>
                        <form method="post" action="{{ route('movements.withdraw', [$village->id, $group['location'], $group['home']]) }}">
                            @csrf
                            <button class="button secondary" type="submit">{{ $side === 'here' ? 'Heimschicken' : 'Zurückholen' }}</button>
                        </form>
                    </div>
                @endforeach
            @endforeach
        </section>

        <section class="card">
            <h2>Rekrutieren</h2>
            @error('amount') <p class="error">{{ $message }}</p> @enderror
            <ul class="buildings">
                @foreach ($recruitable as $row)
                    <li class="recruit">
                        <svg class="portrait unit-art" viewBox="-38 -72 76 82" aria-hidden="true">@include('village.troop-art', ['unit' => $row['unit']])</svg>
                        <div>
                        <div class="building-head">
                            <strong>{{ $row['unit']->label() }}</strong>
                            <span class="level none">{{ $row['unit']->building()->label() }}</span>
                        </div>
                        <p>Angriff {{ $row['unit']->stat('attack') }} · Verteidigung {{ $row['unit']->stat('defense') }} · Tragkraft {{ $row['unit']->stat('carry') }} · Bevölkerung {{ $row['unit']->population() }}</p>
                        <div class="upgrade">
                            <ul class="cost" aria-label="Kosten je Einheit">
                                @foreach (Resource::cases() as $resource)
                                    <li><img src="/img/{{ $resource->value }}.svg" alt="{{ $resource->label() }}" width="18" height="18">{{ Format::number($row['cost'][$resource->value]) }}</li>
                                @endforeach
                                <li><img src="/img/time.svg" alt="Ausbildungszeit" width="18" height="18">{{ Format::duration($row['duration']) }}</li>
                            </ul>
                            @if ($row['obstacle'])
                                <p class="obstacle">{{ $row['obstacle'] }}</p>
                            @elseif ($row['max'] < 1)
                                <p class="obstacle">Zu wenig Rohstoffe oder Platz.</p>
                            @else
                                <form class="amount-form" method="post" action="{{ route('troops.recruit', $village->id) }}">
                                    @csrf
                                    <input type="hidden" name="unit" value="{{ $row['unit']->value }}">
                                    <input class="amount" name="amount" type="number" inputmode="numeric" min="1" max="{{ $row['max'] }}" required aria-label="Anzahl {{ $row['unit']->label() }}">
                                    <button class="linkbutton" type="button" data-fill="{{ $row['max'] }}">max. {{ Format::number($row['max']) }}</button>
                                    <button class="button" type="submit">Ausbilden</button>
                                </form>
                            @endif
                        </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($stationed['own'])
            <section class="card send disband" id="entlassen">
                <h2>Truppen entlassen</h2>
                <p>Entlassene Truppen sind für immer weg und machen Platz im Bauernhof. Rohstoffe bekommst du nicht zurück.</p>
                @if ($errors->hasAny(['units', 'units.*', 'confirm']))
                    <p class="notice bad" role="alert">{{ $errors->first('units') ?: ($errors->first('units.*') ?: $errors->first('confirm')) }}</p>
                @endif
                <form method="post" action="{{ route('troops.disband', $village->id) }}">
                    @csrf
                    <table>
                        <thead><tr><th scope="col">Einheit</th><th scope="col">Anzahl</th></tr></thead>
                        <tbody>
                            @foreach (App\Enums\Unit::cases() as $unit)
                                @if ($count = $stationed['own'][$unit->value] ?? 0)
                                    <tr>
                                        <th scope="row"><label for="disband-{{ $unit->value }}">{{ $unit->label() }}</label>
                                            <button class="linkbutton" type="button" data-fill="{{ $count }}" data-target="disband-{{ $unit->value }}">alle {{ Format::number($count) }}</button></th>
                                        <td><input class="amount" id="disband-{{ $unit->value }}" name="units[{{ $unit->value }}]" type="number" inputmode="numeric" min="0" max="{{ $count }}"></td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                    <label class="check"><input type="checkbox" name="confirm" value="1" required> Ja, diese Truppen endgültig entlassen</label>
                    <button class="button danger" type="submit">Entlassen</button>
                </form>
            </section>
        @endif
    </div>
</x-layout>
