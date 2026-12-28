@use(App\Enums\Building)
@use(App\Enums\Perspective)
@use(App\Enums\ReportType)
@use(App\Support\Format)
@php($type = $recipient->report->type)
@php($attacking = $recipient->perspective === Perspective::Attacker)
<x-layout :title="$recipient->title()">
    <section class="card report">
        <h1>{{ $recipient->title() }}</h1>
        <p class="hint">{{ $recipient->report->occurred_at->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i:s') }} Uhr</p>
        <dl class="facts">
            @foreach (['attacker' => $type === ReportType::Spy ? 'Spion' : 'Angreifer', 'defender' => 'Ziel'] as $side => $label)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd><a href="{{ route('map.village', $data[$side]['village_id']) }}">{{ $data[$side]['village'] }}</a> ({{ $data[$side]['x'] }}|{{ $data[$side]['y'] }})<br>{{ $data[$side]['user'] ?? 'Niemand' }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($type === ReportType::Attack)
            @if ($data['conquered'])
                <p class="notice full">{{ $attacking ? 'Das Dorf gehört jetzt dir. Deine überlebenden Truppen sichern es, ein Statthalter ist als Verwalter geblieben.' : 'Das Dorf hat einen neuen Besitzer. Seine Truppen und laufenden Aufträge sind verloren.' }}</p>
            @endif
            <x-losses title="Angreifer" :amounts="$data['sent']" :lost="$data['lost']" />
            @isset($data['defenders'])
                <x-losses title="Verteidiger" :amounts="$data['defenders']" :lost="$data['defenders_lost']" />
                @if ($data['wall'][0] !== $data['wall'][1])
                    <p>Rammböcke haben den Wall von Stufe {{ $data['wall'][0] }} auf {{ $data['wall'][1] }} beschädigt.</p>
                @elseif ($data['wall'][0] > 0)
                    <p>Wall: Stufe {{ $data['wall'][0] }}</p>
                @endif
            @else
                <h2>Verteidiger</h2>
                <p>Niemand ist zurückgekehrt, um von der Verteidigung zu berichten.</p>
            @endisset
            @if ($data['loyalty'])
                <p>Die Zustimmung im Dorf sank von {{ $data['loyalty'][0] }} auf {{ $data['loyalty'][1] }}.</p>
            @endif
            @if ($data['loot'])
                <h2>Beute</h2>
                <x-amounts :resources="$data['loot']" />
                @if ($attacking)
                    <p class="hint">{{ Format::number(array_sum($data['loot'])) }} von {{ Format::number($data['carry']) }} Tragkraft genutzt</p>
                @endif
            @endif
        @elseif ($type === ReportType::Support)
            <p>{{ $data['won'] ? 'Der Angreifer hat gewonnen.' : 'Der Angriff wurde abgewehrt.' }}</p>
            <x-losses title="Deine Truppen dort" :amounts="$data['sent']" :lost="$data['lost']" />
        @elseif (! $attacking)
            <p>Deine Wachen haben {{ Format::number($data['lost']['scout']) }} {{ $data['lost']['scout'] === 1 ? 'fremden Späher' : 'fremde Späher' }} gefasst.</p>
        @else
            <x-losses title="Späher" :amounts="$data['sent']" :lost="$data['lost']" label="Gesendet" />
            @if ($data['found'] === null)
                <p>Keiner deiner Späher ist zurückgekehrt.</p>
            @else
                <h2>Rohstoffe im Dorf</h2>
                <x-amounts :resources="$data['found']['resources']" />
                <h2>Truppen im Dorf</h2>
                @if ($data['found']['troops']) <x-units :amounts="$data['found']['troops']" /> @else <p>Keine Truppen.</p> @endif
                @isset($data['found']['troops_away'])
                    <h2>Truppen außerhalb</h2>
                    @if ($data['found']['troops_away']) <x-units :amounts="$data['found']['troops_away']" /> @else <p>Keine Truppen.</p> @endif
                @endisset
                @isset($data['found']['buildings'])
                    <h2>Gebäude</h2>
                    <ul class="unit-list">
                        @foreach (Building::cases() as $building)
                            @isset($data['found']['buildings'][$building->value])
                                <li>{{ $building->label() }} <strong>{{ $data['found']['buildings'][$building->value] }}</strong></li>
                            @endisset
                        @endforeach
                    </ul>
                @endisset
            @endif
        @endif

        <div class="actions">
            @if ($type === ReportType::Spy && $attacking && $data['found'] !== null)
                <a class="button" href="{{ route('simulator', ['d' => $data['found']['troops'], 'wall' => $data['found']['buildings'][Building::Wall->value] ?? null]) }}">Angriff simulieren</a>
            @endif
            <a class="button secondary" href="{{ route('reports.index') }}">Alle Berichte</a>
            <form method="post" action="{{ route('reports.destroy', $recipient->id) }}">
                @csrf
                <button class="button secondary" type="submit">Löschen</button>
            </form>
        </div>
    </section>
</x-layout>
