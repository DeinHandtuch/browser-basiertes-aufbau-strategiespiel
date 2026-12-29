@use(App\Support\Format)
<x-layout title="Truppen" script>
    <div class="village-head centered">
        <h1>Truppen</h1>
        <x-village-nav :village="$village" route="troops.show"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
        <p><x-attacks :count="$attacks" :village="$village" /> <x-population :used="$population" :capacity="$populationCapacity" :village="$village" /></p>
    </div>

    <x-resource-bar :resources="$resources" :capacity="$capacity" />

    <div class="stack">
        <x-movements :movements="$movements" :village="$village" />

        @if ($training->isNotEmpty())
            <section class="card">
                <h2>In Ausbildung</h2>
                @include('troops.training')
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

        @foreach ($recruitable as $group)
            <section class="card">
                <h2><a href="{{ route('village.building', [$village->id, $group['building']]) }}">{{ $group['building']->label() }}</a></h2>
                @include('troops.recruit', ['rows' => $group['rows']])
            </section>
        @endforeach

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
