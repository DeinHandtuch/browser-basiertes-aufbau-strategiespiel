@use(App\Support\Format)
@php($loyalty = config('game.combat.loyalty'))
<x-layout :title="$world->name">
    <div class="village-head">
        <div>
            <h1>{{ $world->name }}</h1>
            <p>Geschwindigkeit {{ Format::factor($world->speed) }}x{{ $world->isFinished() ? ' · entschieden' : ($world->is_open ? '' : ' · geschlossen für neue Spieler') }}</p>
        </div>
        <p><a href="{{ route('home') }}">Alle Welten</a></p>
    </div>
    <div class="columns">
        <div class="stack">
            <section class="card">
                <h2>Überblick</h2>
                <dl class="facts">
                    <div><dt>Geschwindigkeit</dt><dd>{{ Format::factor($world->speed) }}x</dd></div>
                    <div><dt>Tempo der Truppen</dt><dd>{{ Format::factor($world->troop_speed) }}x</dd></div>
                    <div><dt>Gestartet</dt><dd><x-when :time="$world->created_at" /></dd></div>
                    <div><dt>Beitritt</dt><dd>{{ $world->is_open ? 'offen' : 'geschlossen' }}</dd></div>
                    <div><dt>Karte</dt><dd>{{ config('game.world.size') }} x {{ config('game.world.size') }} Felder</dd></div>
                    <div><dt>Spieler</dt><dd>{{ Format::number($world->players_count) }}{{ $world->max_players === null ? '' : ' von höchstens '.Format::number($world->max_players) }}</dd></div>
                    <div><dt>Dörfer von Spielern</dt><dd>{{ Format::number($villages) }}</dd></div>
                    <div><dt>Barbarendörfer</dt><dd>{{ Format::number($abandoned) }}</dd></div>
                    <div><dt>Neue Barbarendörfer je Spieler</dt><dd>{{ $world->abandoned_per_player }}</dd></div>
                    <div><dt>Stämme</dt><dd>{{ Format::number($tribes) }}</dd></div>
                </dl>
                @if ($world->isFinished() && ! ($isPlayer && auth()->user()->allVillages()->where('world_id', $world->id)->exists()))
                    <p class="notice full">Diese Welt ist entschieden und nimmt niemanden mehr auf.</p>
                @elseif (! $isPlayer && $world->isFull($world->players_count))
                    <p class="notice full">Diese Welt ist voll.</p>
                @else
                <form method="post" action="{{ route('worlds.enter', $world->id) }}">@csrf<button class="button" type="submit">{{ $world->isFinished() ? 'Welt ansehen' : ($isPlayer ? 'In dieser Welt spielen' : 'Dieser Welt beitreten') }}</button></form>
                @endif
            </section>
            <section class="card">
                <h2>Siegziel: {{ $world->goal->label() }}</h2>
                <x-goal-news :world="$world" />
                <x-goal-rule :world="$world" />
                @if ($front && $frontName !== null)
                    <p>Gerade vorn: <strong>{{ $frontName }}</strong> mit {{ $world->goal->isDominance() ? Format::decimal(floor($front->villages * 1000 / $villages) / 10).' % der Spielerdörfer' : Format::number($front->points).' Punkten' }}.</p>
                @endif
            </section>
            <section class="card">
                <h2>So schnell läuft es hier</h2>
                <dl class="facts">
                    <div><dt>Anfängerschutz</dt><dd>{{ $world->protection_hours > 0 ? Format::factor($world->protection_hours).' Std.' : 'keiner' }}</dd></div>
                    <div><dt>Holzfäller Stufe 1 liefert</dt><dd>{{ Format::number($woodPerHour) }} Holz je Std.</dd></div>
                    <div><dt>Holzfäller auf Stufe 2 ausbauen</dt><dd>{{ Format::duration($buildMs) }} Std.</dd></div>
                    <div><dt>Speerträger laufen ein Feld in</dt><dd>{{ Format::duration((int) (config('game.units.spearman.minutes_per_field') * 60_000 / $world->troop_speed)) }} Std.</dd></div>
                    <div><dt>Barbarendörfer wachsen um eine Stufe</dt><dd>{{ $world->growthSeconds() === null ? 'nie' : 'alle '.Format::duration($world->growthSeconds() * 1000).' Std.' }}</dd></div>
                </dl>
            </section>
            <section class="card">
                <h2>Regeln</h2>
                <dl class="facts">
                    <div><dt>Größtes Lager</dt><dd>{{ Format::number($maxStorage) }} je Rohstoff</dd></div>
                    <div><dt>Siegreicher Angriff mit Statthalter</dt><dd>senkt die Zustimmung um {{ $loyalty['drop_min'] }} bis {{ $loyalty['drop_max'] }}</dd></div>
                    <div><dt>Zustimmung erholt sich</dt><dd>{{ $world->loyalty_per_hour > 0 ? 'um '.Format::factor($world->loyalty_per_hour).' je Std.' : 'nicht' }}</dd></div>
                    <div><dt>Zustimmung nach einer Eroberung</dt><dd>{{ $loyalty['after_conquest'] }} von {{ $loyalty['max'] }}</dd></div>
                </dl>
            </section>
        </div>
        <div class="stack">
            @foreach ([['Stärkste Spieler', $topPlayers, 'Noch spielt hier niemand.'], ['Stärkste Stämme', $topTribes, 'Noch gibt es keinen Stamm.']] as [$title, $rows, $empty])
                <section class="card ranking">
                    <h2>{{ $title }}</h2>
                    @if ($rows->isEmpty())
                        <p>{{ $empty }}</p>
                    @else
                        <table>
                            <thead><tr><th scope="col">Platz</th><th scope="col">Name</th><th scope="col">Punkte</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr><td>{{ $row->place }}</td><th scope="row">{{ $row->name }}@if ($row->tag) <small>[{{ $row->tag }}]</small>@endif</th><td>{{ Format::number($row->points) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-layout>
