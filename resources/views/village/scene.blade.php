{{-- Gezeichnetes Dorf: Jedes Gebäude ist ein Link zu seiner Seite. --}}
@use(App\Enums\Building)
@use(App\Enums\Unit)
@use(App\Support\Format)
@php
    // Von hinten nach vorn, damit vordere Gebäude hintere überdecken. Der Wall kommt zuerst.
    $places = [
        'wall' => [320, 720], 'iron_mine' => [160, 122], 'residence' => [320, 134], 'clay_pit' => [480, 122],
        'woodcutter' => [98, 252], 'storage' => [246, 252], 'market' => [394, 252], 'farm' => [542, 252],
        'barracks' => [116, 388], 'headquarters' => [320, 388], 'stable' => [524, 388],
        'hideout' => [186, 512], 'workshop' => [454, 512],
    ];
    $rows = collect($buildings)->keyBy(fn (array $row): string => $row['building']->value);
    $present = $troops ? collect(Unit::cases())->filter(fn (Unit $unit): bool => isset($troops[$unit->value]))->values() : null;
    // Je Gebäude die Ausbildung, die gerade an der Reihe ist
    $drills = $training->reverse()->keyBy(fn ($order): string => $order->unit->building()->value);
    $wallPath = 'M250 720H140L22 602V166L140 34H500L618 166V602L500 720H390';
@endphp
<section class="card scene-card">
    <div class="scene-head">
        <h2>Dorfansicht</h2>
        <strong>{{ Format::number($village->points) }} Punkte</strong>
        <a class="has-tip" href="{{ route('map', ['x' => $village->x, 'y' => $village->y]) }}" aria-label="Koordinaten {{ $village->x }}|{{ $village->y }}, auf der Karte zeigen"><img src="/img/compass.svg" alt="" width="22" height="22">{{ $village->x }}|{{ $village->y }}<span class="tip" aria-hidden="true">Koordinaten</span></a>
    </div>
    {{-- Beim Wechsel zwischen Tag und Nacht lädt sich die Seite neu. --}}
    <svg @class(['scene', 'night' => $daylight->isNight]) @if ($daylight->changesAt) data-reload-after="{{ (int) $now->diffInMilliseconds($daylight->changesAt) }}" @endif viewBox="0 0 640 772" role="group" aria-label="Gebäude in deinem Dorf">
        <defs><radialGradient id="lamp"><stop offset="0" stop-color="#ffd873" stop-opacity=".75"/><stop offset="1" stop-color="#ffb347" stop-opacity="0"/></radialGradient></defs>
        <g class="art">
        <path d="M0 0h640v772H0z" fill="#a9c088"/>
        <path d="M140 34H500L618 166V602L500 720H140L22 602V166z" fill="#c3cf9b"/>
        <path d="M320 772V400M320 400L116 392M320 400L524 392M320 400L246 256M320 400L394 256M246 262H98M394 262H542M246 256L160 130M394 256L480 130M320 262V130M320 470L186 520M320 470L454 520" fill="none" stroke="#dcc99a" stroke-width="20" stroke-linecap="round" stroke-linejoin="round"/>
        <ellipse cx="320" cy="396" rx="92" ry="40" fill="#dcc99a"/>
        @foreach ([[20, 60], [52, 34], [590, 40], [622, 78], [24, 706], [60, 738], [606, 682], [580, 734], [100, 720], [530, 726]] as [$x, $y])
            <circle cx="{{ $x }}" cy="{{ $y }}" r="19" fill="#5f8c56"/><circle cx="{{ $x - 5 }}" cy="{{ $y - 6 }}" r="11" fill="#7aa66b"/>
        @endforeach
        </g>
        {{-- Truppenplatz: alle Einheiten, die gerade im Dorf stehen --}}
        <a class="plot" href="{{ route('troops.show', $village->id) }}" aria-label="Truppen im Dorf: {{ $present ? $present->map(fn (Unit $unit): string => Format::number($troops[$unit->value]).' '.$unit->label())->implode(', ') : 'keine' }}">
            <rect class="art" x="72" y="552" width="496" height="86" rx="16" fill="#dcc99a" stroke="#b79f68" stroke-width="3"/>
            @forelse ($present ?? [] as $unit)
                <g transform="translate({{ 320 + ($loop->index - ($loop->count - 1) / 2) * 69 }} 614)">
                    <title>{{ Format::number($troops[$unit->value]) }} {{ $unit->label() }}</title>
                    <g class="art" transform="scale(.86)">@include('village.troop-art')</g>
                    <text class="troop-count" y="19">{{ Format::short($troops[$unit->value]) }}</text>
                </g>
            @empty
                <text class="plot-name" x="320" y="601">Keine Truppen im Dorf</text>
            @endforelse
        </a>
        @foreach ($places as $key => [$x, $y])
            @php
                $row = $rows[$key];
                $building = $row['building'];
                $level = $row['level'];
                // Passt über das Gebäude: höchstens drei Zeiten. Die Listen unter der Zeichnung zeigen alle.
                $drill = $drills->get($building->value);
                $orders = $queue->where('building', $building)->take($drill ? 2 : 3)->values();
                $drillLeft = $drill ? $drill->finishes_at->getTimestampMs() - $now->getTimestampMs() : 0;
                $stage = max(1, (int) ceil(3 * $level / $building->maxLevel()));
            @endphp
            <a href="{{ route('village.building', [$village->id, $building]) }}" @class(['plot', 'empty' => $level === 0]) aria-label="{{ $building->label() }}, {{ $level > 0 ? "Stufe {$level}" : 'nicht gebaut' }}{{ $orders->isNotEmpty() ? ', wird ausgebaut' : '' }}{{ $drill ? ", bildet {$drill->unit->label()} aus" : '' }}">
                @if ($building === Building::Wall)
                    <g class="art">
                    @if ($level > 0)
                        <path d="{{ $wallPath }}" fill="none" stroke="#8f8a79" stroke-width="{{ 14 + 3 * $stage }}" stroke-linejoin="round"/>
                        <path d="{{ $wallPath }}" fill="none" stroke="#cfcabb" stroke-width="{{ 6 + 2 * $stage }}" stroke-dasharray="16 5" transform="translate(0 -4)"/>
                    @else
                        <path d="{{ $wallPath }}" fill="none" stroke="#8b7a55" stroke-width="4" stroke-dasharray="5 13" stroke-linecap="round"/>
                    @endif
                    </g>
                @endif
                <g transform="translate({{ $x }} {{ $y }})">
                    <rect x="-70" y="-78" width="140" height="112" fill="transparent"/>
                    @if ($level > 0)
                        <g class="art" transform="scale({{ .82 + .06 * $stage }})">@include('village.art')</g>
                        @if ($daylight->isNight)
                            {{-- Licht: dieselbe Zeichnung noch einmal, davon sind nur die Fenster sichtbar --}}
                            <ellipse cx="4" cy="-8" rx="58" ry="30" fill="url(#lamp)"/>
                            <g class="lights" transform="scale({{ .82 + .06 * $stage }})" aria-hidden="true">@include('village.art')</g>
                        @endif
                        <circle class="plot-level" cx="52" cy="-52" r="17"/>
                        <text class="plot-number" x="52" y="-45">{{ $level }}</text>
                    @else
                        <path class="art" d="M0-38l56 26L0 14l-56-26z" fill="#dcc99a" stroke="#8b7a55" stroke-width="3" stroke-dasharray="8 6"/>
                        <path d="M0-23v22M-15-12h30" stroke="#8b7a55" stroke-width="5" stroke-linecap="round"/>
                    @endif
                    @if ($drill)
                        {{-- Zwei übende Figuren vor dem Gebäude, darüber die Restzeit --}}
                        @foreach (in_array($drill->unit, [Unit::Ram, Unit::Governor], true) ? [0] : [-19, 19] as $side)
                            <g class="art" transform="translate({{ $side - 6 }} 13) scale({{ $side > 0 ? -.56 : .56 }} .56)"><g @class(['drill', 'second' => $side > 0])>@include('village.troop-art', ['unit' => $drill->unit])</g></g>
                        @endforeach
                        <rect class="plot-drill" x="-74" y="-62" width="106" height="28" rx="14"/>
                        <text class="plot-time" x="-21" y="-41" data-countdown="{{ $drillLeft }}" data-done="gleich" data-reload>{{ Format::duration($drillLeft) }}</text>
                    @endif
                    @foreach ($orders as $order)
                        @php
                            // Von unten nach oben, über der Ausbildung und neben der Stufe
                            $place = $loop->index + ($drill ? 1 : 0);
                            $shift = ! $drill && $place === 1 ? -21 : 0;
                            $lift = 32 * $place + ($drill ? 36 : 0);
                            $left = $order->finishes_at->getTimestampMs() - $now->getTimestampMs();
                        @endphp
                        <rect class="plot-work" x="{{ $shift - 53 }}" y="{{ -30 - $lift }}" width="106" height="28" rx="14"/>
                        <text class="plot-time" x="{{ $shift }}" y="{{ -9 - $lift }}" data-countdown="{{ $left }}" data-done="gleich" data-reload>{{ Format::duration($left) }}</text>
                    @endforeach
                    <text class="plot-name" y="32">{{ $building->label() }}</text>
                </g>
            </a>
        @endforeach
    </svg>
    @if ($troops)
        <div class="scene-troops"><strong>Truppen im Dorf</strong><x-units :amounts="$troops" /></div>
    @endif
    <p class="hint">Tippe auf ein Gebäude, um mehr zu erfahren. Die Zahl zeigt die Stufe, gestrichelte Flächen sind noch frei.@if ($daylight->changesAt) Die Sonne geht um {{ $daylight->changesAt->timezone(config('game.world.display_timezone'))->format('H:i') }} Uhr {{ $daylight->isNight ? 'auf' : 'unter' }}.@endif</p>
</section>
