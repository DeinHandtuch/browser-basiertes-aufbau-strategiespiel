<x-layout title="Karte" script="map">
    <div class="village-head centered">
        <h1>Karte</h1>
        <x-village-nav :village="$home" :url="fn ($other) => route('map', ['dorf' => $other->id])"><a class="name" href="{{ route('village.show', $home->id) }}" title="Zurück ins Dorf">{{ $home->name }}</a></x-village-nav>
    </div>

    <div class="map-page" id="karte" data-map data-x="{{ $x }}" data-y="{{ $y }}" data-max="{{ $max }}" data-villages="{{ route('map.villages') }}" data-nearby="{{ route('map.nearby') }}" data-village="{{ url('/spiel/karte/dorf') }}">
        <section class="card map-card" aria-label="Kartenausschnitt">
            <div class="map-tools">
                <a class="button secondary" href="{{ route('map') }}#karte" data-goto="{{ $home->x }}|{{ $home->y }}">Mein Dorf</a>
                <form class="map-jump" method="get" action="{{ route('map') }}#karte">
                    <label>X <input name="x" type="number" inputmode="numeric" min="0" max="{{ $max }}" value="{{ $x }}" required></label>
                    <label>Y <input name="y" type="number" inputmode="numeric" min="0" max="{{ $max }}" value="{{ $y }}" required></label>
                    <button class="button" type="submit">Los</button>
                </form>
            </div>

            {{-- map.js ersetzt dieses Gitter durch die verschiebbare Karte. --}}
            <div class="map">
                <span class="axis"></span>
                @foreach ($columns as $column)
                    <span @class(['axis', 'edge' => abs($column - $x) > $edge])>{{ $column >= 0 && $column <= $max ? $column : '' }}</span>
                @endforeach
                @foreach ($rows as $row)
                    @php($edgeRow = abs($row - $y) > $edge)
                    <span @class(['axis', 'edge' => $edgeRow])>{{ $row >= 0 && $row <= $max ? $row : '' }}</span>
                    @foreach ($columns as $column)
                        @php($village = $fields->get("{$column}|{$row}"))
                        @php($hidden = $edgeRow || abs($column - $x) > $edge)
                        @if ($column < 0 || $row < 0 || $column > $max || $row > $max)
                            <span @class(['tile', 'void', 'edge' => $hidden])></span>
                        @elseif ($village)
                            <a @class(['tile', 'village', $kind($village->user_id), 'stage-'.App\Game\WorldMap::stage($village->points), 'edge' => $hidden]) href="{{ route('map.village', $village->id) }}"
                                title="{{ $village->name }} ({{ $column }}|{{ $row }})" aria-label="{{ $village->name }}, {{ $column }}|{{ $row }}"></a>
                        @else
                            {{-- Landschaft ist nur Verzierung, für jedes Feld aber immer gleich. Dieselbe Formel steht in map.js. --}}
                            @php($noise = ($column * 374761 + $row * 668265) % 1000003)
                            <span @class(['tile', 'land-'.($noise * ($noise % 1009 + 7) % 1000003 % 8), 'edge' => $hidden])></span>
                        @endif
                    @endforeach
                @endforeach
            </div>
            <p class="hint map-help" hidden>Ziehe die Karte mit der Maus oder dem Finger. Die Pfeiltasten gehen auch.</p>
        </section>

        <section class="card map-card world-map">
            <h2>Ganze Welt</h2>
            <svg viewBox="-2 -2 {{ $max + 5 }} {{ $max + 5 }}" data-overview data-settled="{{ implode(' ', $settled) }} {{ $settled[2] }}" role="img" aria-label="Weltkarte mit allen {{ $total }} Dörfern">
                <rect class="ground" x="-2" y="-2" width="{{ $max + 5 }}" height="{{ $max + 5 }}"/>
                @foreach ($dots as $type => $path)
                    <path class="dots {{ $type }}" d="{{ $path }}"/>
                @endforeach
                <rect class="frame" x="{{ $x - 6.5 }}" y="{{ $y - 6.5 }}" width="13" height="13"/>
            </svg>
            <button class="button secondary" type="button" data-zoom hidden>Heranzoomen</button>
            <ul class="legend">
                <li><span class="tile village own"></span><span class="dot own"></span>Deine Dörfer</li>
                @isset ($dots['ally'])<li><span class="tile village ally"></span><span class="dot ally"></span>Dein Stamm</li>@endisset
                <li><span class="tile village foreign"></span><span class="dot foreign"></span>Andere Spieler</li>
                <li><span class="tile village abandoned"></span><span class="dot abandoned"></span>Verlassen</li>
            </ul>
            <h2 class="stages-title">Burgen nach Punkten</h2>
            <ul class="legend stages">
                @foreach (range(0, 4) as $stage)
                    <li><span class="tile village stage-{{ $stage }}"></span>{{ $stage === 0 ? 'unter '.App\Support\Format::number(config('game.world.map_stage_points')) : 'ab '.App\Support\Format::number($stage * config('game.world.map_stage_points')) }}</li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="card nearby">
        @include('map.nearby')
    </section>
</x-layout>
