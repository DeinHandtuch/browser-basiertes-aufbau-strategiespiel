@use(App\Support\Format)
<x-layout title="Truppen senden" script>
    <div class="village-head centered">
        <h1>Truppen senden</h1>
        {{-- Das Ziel bleibt beim Wechseln gleich und steht selbst nicht zur Auswahl. --}}
        <x-village-nav :village="$village" :except="$target->id" :url="fn ($other) => route('movements.create', [$other->id, $target->id])"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
    </div>
    <section class="card send">
        <p>Von {{ $village->name }} nach <a href="{{ route('map.village', $target->id) }}">{{ $target->name }}</a> ({{ $target->x }}|{{ $target->y }}), {{ Format::decimal($distance) }} Felder.</p>

        @if ($targetProtected)
            <p class="notice full">Dieser Spieler steht unter Anfängerschutz. Du kannst ihn nur unterstützen.</p>
        @endif
        @if ($sameTribe)
            <p class="notice full">Dieses Dorf gehört jemandem aus deinem Stamm.</p>
        @endif
        @if ($losesProtection)
            <p class="notice bad">Greifst du diesen Spieler an, auch nur mit Spähern, endet dein eigener Anfängerschutz sofort.</p>
        @endif
        @if ($errors->hasAny(['type', 'units', 'units.*']))
            <p class="notice bad" role="alert">{{ $errors->first('type') ?: ($errors->first('units') ?: $errors->first('units.*')) }}</p>
        @endif

        <form method="post" action="{{ route('movements.store', [$village->id, $target->id]) }}">
            @csrf
            <table>
                <thead><tr><th scope="col">Einheit</th><th scope="col">Laufzeit</th><th scope="col">Anzahl</th></tr></thead>
                <tbody>
                    @foreach ($units as $row)
                        <tr>
                            <th scope="row"><label for="unit-{{ $row['unit']->value }}"><x-unit-icon :unit="$row['unit']" />{{ $row['unit']->label() }}</label>
                                @if ($row['available'] > 0)
                                    <button class="linkbutton" type="button" data-fill="{{ $row['available'] }}" data-toggle data-target="unit-{{ $row['unit']->value }}">alle {{ Format::number($row['available']) }}</button>
                                @else
                                    <small>keine im Dorf</small>
                                @endif
                            </th>
                            <td>{{ Format::duration($row['travel']) }}</td>
                            <td><input class="amount" id="unit-{{ $row['unit']->value }}" name="units[{{ $row['unit']->value }}]" type="number" inputmode="numeric" min="0" max="{{ $row['available'] }}" value="{{ old('units.'.$row['unit']->value) }}" data-travel="{{ $row['travel'] }}" @disabled($row['available'] < 1)></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p>Laufzeit: <strong data-travel-total>richtet sich nach der langsamsten Einheit</strong></p>
            @if (in_array(App\Enums\MovementType::Attack, $types, true))
                <p class="hint">Sind Späher dabei, spionieren sie das Dorf automatisch aus. Schickst du nur Späher, wird nicht gekämpft.</p>
            @endif
            <div class="actions">
                @foreach ($types as $type)
                    <button @class(['button', 'secondary' => ! $loop->first]) type="submit" name="type" value="{{ $type->value }}">{{ ['attack' => 'Angreifen', 'support' => 'Unterstützen'][$type->value] }}</button>
                @endforeach
            </div>
        </form>
    </section>
</x-layout>
