@use(App\Enums\Building)
@use(App\Enums\Unit)
@use(App\Support\Format)
<x-layout title="Angriffssimulator" script>
    <div class="village-head centered">
        <h1>Angriffssimulator</h1>
        {{-- Was schon eingetragen ist, geht beim Wechseln mit. --}}
        <x-village-nav :village="$village" :url="fn ($other) => route('simulator', array_filter(['dorf' => $other->id, 'a' => $attackers, 'd' => $defenders, 'wall' => $wall]))"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
    </div>
    <div class="columns simulator">
        <form class="card" method="get" action="{{ route('simulator') }}#ergebnis">
            <p>Trage ein, wer angreift und wer verteidigt. Gerechnet wird genau wie im echten Kampf, es wird aber nichts losgeschickt.</p>
            <table>
                <thead><tr><th scope="col">Einheit</th><th scope="col">Angreifer</th><th scope="col">Verteidiger</th></tr></thead>
                <tbody>
                    @foreach (Unit::cases() as $unit)
                        <tr>
                            <th scope="row"><x-unit-icon :unit="$unit" />{{ $unit->label() }}
                                @if (($available[$unit->value] ?? 0) > 0)
                                    <button class="linkbutton" type="button" data-fill="{{ $available[$unit->value] }}" data-toggle data-target="a-{{ $unit->value }}" aria-label="Alle {{ Format::number($available[$unit->value]) }} {{ $unit->label() }} aus {{ $village->name }} einsetzen">alle {{ Format::number($available[$unit->value]) }}</button>
                                @endif
                            </th>
                            @foreach (['a' => $attackers, 'd' => $defenders] as $side => $amounts)
                                <td><input class="amount" id="{{ $side }}-{{ $unit->value }}" name="{{ $side }}[{{ $unit->value }}]" type="number" inputmode="numeric" min="0" max="10000000" value="{{ $amounts[$unit->value] ?? '' }}" aria-label="{{ $unit->label() }}, {{ $side === 'a' ? 'Angreifer' : 'Verteidiger' }}"></td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row"><label for="wall">Stufe des Walls</label></th>
                        <td></td>
                        <td><input class="amount" id="wall" name="wall" type="number" inputmode="numeric" min="0" max="{{ Building::Wall->maxLevel() }}" value="{{ $wall ?: '' }}"></td>
                    </tr>
                </tbody>
            </table>
            @if ($available)
                <p class="hint">„alle“ setzt die Truppen ein, die gerade in {{ $village->name }} stehen. Ein zweiter Klick nimmt sie wieder heraus.</p>
            @endif
            <div class="actions">
                <button class="button" type="submit">Berechnen</button>
                <a class="button secondary" href="{{ route('simulator') }}">Leeren</a>
            </div>
        </form>

        <section class="card report" id="ergebnis" aria-label="Ergebnis">
            @if ($result === null)
                <h2>Ergebnis</h2>
                <p>Hier siehst du, wer gewinnt, welche Verluste es gibt und wie viele Truppen du mindestens brauchst.</p>
                <p class="hint">Tipp: Waren Späher dabei, führt im Bericht ein Knopf hierher, die gesehenen Truppen sind dann schon eingetragen.</p>
            @elseif ($result['spy'])
                <h2>Spionage</h2>
                <p>Nur Späher: Es wird nicht gekämpft, sie spionieren das Dorf aus.</p>
                <p><strong>{{ $result['lost'] < $result['sent'] ? 'Die Spionage gelingt.' : 'Kein Späher kommt zurück.' }}</strong> Du verlierst {{ Format::number($result['lost']) }} von {{ Format::number($result['sent']) }} Spähern.</p>
            @else
                @php($battle = $result['battle'])
                @if ($attackers)
                    <h2>{{ $battle->won ? 'Der Angreifer gewinnt' : 'Der Verteidiger gewinnt' }}</h2>
                    <p>Angriff {{ Format::number($result['attack']) }} gegen Verteidigung {{ Format::number((int) round($result['defense'])) }}{{ $battle->wallAfter > 0 ? ' mit Wall' : '' }}</p>
                    <x-losses title="Angreifer" :amounts="$attackers" :lost="$battle->attackersLost" />
                    <x-losses title="Verteidiger" :amounts="$defenders" :lost="$battle->defendersLost[0]" />
                    @if ($battle->wallAfter < $wall)
                        <p>Rammböcke beschädigen den Wall von Stufe {{ $wall }} auf {{ $battle->wallAfter }}.</p>
                    @endif
                    @if ($battle->won)
                        <p>Die Überlebenden können {{ Format::number($result['carry']) }} Rohstoffe tragen.@if ($result['governor']) Ein Statthalter überlebt und senkt die Zustimmung im Dorf um {{ config('game.combat.loyalty.drop_min') }} bis {{ config('game.combat.loyalty.drop_max') }}.@endif</p>
                    @endif
                    <h2>{{ $battle->won ? 'So viele hätten gereicht' : 'So viele brauchst du' }}</h2>
                    <p>In deiner Mischung gewinnst du ab:</p>
                    <x-units :amounts="$result['mixture']" />
                @endif
                <h2>Mit nur einer Einheit</h2>
                <table>
                    <thead><tr><th scope="col">Einheit</th><th scope="col">Zum Sieg</th><th scope="col">Höchstens 10 % Verluste</th></tr></thead>
                    <tbody>
                        @foreach ($result['needed'] as $unit => $needed)
                            <tr><th scope="row"><x-unit-icon :unit="Unit::from($unit)" />{{ Unit::from($unit)->label() }}</th><td>{{ Format::number($needed['win']) }}</td><td>{{ Format::number($needed['cheap']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="hint">{{ isset($attackers['ram']) ? 'Deine eingetragenen Rammböcke sind dabei schon mitgerechnet.' : ($wall > 0 ? 'Mit Rammböcken brauchst du weniger, weil sie vor dem Kampf den Wall beschädigen.' : 'Ein Wall im Zieldorf erhöht diese Zahlen.') }}</p>
            @endif
        </section>
    </div>
</x-layout>
