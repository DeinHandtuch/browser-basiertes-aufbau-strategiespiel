@use(App\Support\Format)
<x-layout title="Welten verwalten" script="goal">
    @include('admin.nav')
    <div class="stack">
        <section class="card">
            <h2>Neue Welt</h2>
            <form method="post" action="{{ route('admin.worlds.store') }}">
                @csrf
                <x-field name="name" label="Name" maxlength="30" required />
                <x-field name="speed" label="Geschwindigkeit" type="number" inputmode="decimal" min="0.1" max="5000" step="0.01" value="1" hint="Rohstoffe, Bauen, Ausbildung und Händler. 1 = normal, 10 = zehnmal so schnell." required />
                <x-field name="troop_speed" label="Tempo der Truppen" type="number" inputmode="decimal" min="0.1" max="5000" step="0.01" hint="Wie schnell Truppen über die Karte laufen, 1 = normal. Leer = wie die Geschwindigkeit." />
                <x-field name="loyalty_per_hour" label="Zustimmung je Stunde" type="number" inputmode="decimal" min="0" max="10000" step="0.01" hint="So viele Punkte Zustimmung bekommt ein Dorf je Stunde zurück. 0 = keine. Leer = 1 mal Geschwindigkeit." />
                <x-field name="protection_hours" label="Anfängerschutz in Stunden" type="number" inputmode="decimal" min="0" max="8760" step="0.01" :hint="'So lange kann niemand neue Spieler angreifen. 0 = kein Schutz. Leer = '.config('game.world.protection_hours').' geteilt durch die Geschwindigkeit.'" />
                <x-field name="abandoned_speed" label="Wachstum der Barbarendörfer" type="number" inputmode="decimal" min="0" max="100" step="0.01" value="1" hint="Wird mit der Geschwindigkeit der Welt malgenommen. 0 = sie wachsen nicht, 1 = normal, 2 = doppelt so schnell." required />
                <x-field name="abandoned_per_player" label="Barbarendörfer je Spieler" type="number" inputmode="numeric" min="0" max="100" :value="config('game.world.abandoned.per_player')" :hint="'So viele entstehen für jeden neuen Spieler, zusätzlich zu '.config('game.world.abandoned.initial').' am Anfang.'" required />
                <x-field name="max_players" label="Spielerlimit" type="number" inputmode="numeric" min="1" max="100000" hint="Danach kann niemand mehr beitreten. Leer = unbegrenzt." />
                @include('admin.goal-fields', ['key' => 'neu', 'allowNone' => true])
                <label class="check"><input type="checkbox" name="is_open" value="1" checked> Neue Spieler dürfen beitreten</label>
                <button class="button" type="submit">Welt anlegen</button>
            </form>
        </section>

        @foreach ($worlds as $world)
            <section class="card">
                <h2>{{ $world->name }} @if ($world->isFinished()) <span class="tag">entschieden</span> @elseif (! $world->is_open) <span class="tag">geschlossen</span> @endif</h2>
                <dl class="facts">
                    <div><dt>Geschwindigkeit</dt><dd>{{ Format::factor($world->speed) }}x</dd></div>
                    <div><dt>Tempo der Truppen</dt><dd>{{ Format::factor($world->troop_speed) }}x</dd></div>
                    <div><dt>Zustimmung je Stunde</dt><dd>{{ Format::factor($world->loyalty_per_hour) }}</dd></div>
                    <div><dt>Anfängerschutz</dt><dd>{{ $world->protection_hours > 0 ? Format::factor($world->protection_hours).' Std.' : 'keiner' }}</dd></div>
                    <div><dt>Spieler</dt><dd>{{ Format::number($world->players_count) }}{{ $world->max_players === null ? '' : ' von '.Format::number($world->max_players) }}</dd></div>
                    <div><dt>Barbarendörfer</dt><dd>{{ Format::number($abandoned[$world->id] ?? 0) }}</dd></div>
                    <div><dt>Barbarendörfer je Spieler</dt><dd>{{ $world->abandoned_per_player }}</dd></div>
                    <div><dt>Sie bauen eine Stufe aus</dt><dd>{{ $world->growthSeconds() === null ? 'nie' : 'alle '.Format::duration($world->growthSeconds() * 1000).' Std.' }}</dd></div>
                    <div><dt>Siegziel</dt><dd>{{ $world->goal->label() }}</dd></div>
                </dl>
                @if ($world->isFinished())
                    <p>{{ $world->victory ? "Gewonnen hat {$world->victory->winnerName()}" : 'Zu Ende ohne Sieger' }}, <x-when :time="$world->finished_at" /></p>
                @else
                @if ($world->goal !== App\Enums\WorldGoal::None)
                    <x-goal-rule :world="$world" />
                    <x-goal-news :world="$world" />
                @else
                    <details @if (old('goal_form') === (string) $world->id) open @endif>
                        <summary>Siegziel festlegen</summary>
                        <form method="post" action="{{ route('admin.worlds.goal', $world->id) }}">
                            @csrf
                            @include('admin.goal-fields', ['key' => $world->id])
                            <button class="button" type="submit">Ziel festlegen</button>
                            <p class="hint">Alle Spieler bekommen dazu eine Rundmeldung.</p>
                        </form>
                    </details>
                @endif
                <details>
                    <summary>Einstellungen</summary>
                    <form method="post" action="{{ route('admin.worlds.update', $world->id) }}">
                        @csrf
                        <div class="field"><label for="name-{{ $world->id }}">Name</label><input id="name-{{ $world->id }}" name="name" value="{{ $world->name }}" maxlength="30" required></div>
                        <div class="field"><label for="speed-{{ $world->id }}">Geschwindigkeit</label><input id="speed-{{ $world->id }}" name="speed" type="number" inputmode="decimal" min="0.1" max="5000" step="0.01" value="{{ $world->speed }}" required><p class="hint">Rohstoffe, Bauen, Ausbildung, Händler und Wachstum der Barbarendörfer. Gilt ab dem Speichern. Was schon läuft, wird fertig wie geplant.</p></div>
                        <div class="field"><label for="troops-{{ $world->id }}">Tempo der Truppen</label><input id="troops-{{ $world->id }}" name="troop_speed" type="number" inputmode="decimal" min="0.1" max="5000" step="0.01" value="{{ $world->troop_speed }}" required><p class="hint">Gilt für neue Märsche. Wer schon unterwegs ist, kommt an wie geplant.</p></div>
                        <div class="field"><label for="loyalty-{{ $world->id }}">Zustimmung je Stunde</label><input id="loyalty-{{ $world->id }}" name="loyalty_per_hour" type="number" inputmode="decimal" min="0" max="10000" step="0.01" value="{{ $world->loyalty_per_hour }}" required></div>
                        <div class="field"><label for="protection-{{ $world->id }}">Anfängerschutz in Stunden</label><input id="protection-{{ $world->id }}" name="protection_hours" type="number" inputmode="decimal" min="0" max="8760" step="0.01" value="{{ $world->protection_hours }}" required><p class="hint">0 = kein Schutz. Gilt für neue Spieler. Wer schon geschützt ist, behält sein Ende.</p></div>
                        <div class="field"><label for="growth-{{ $world->id }}">Wachstum der Barbarendörfer</label><input id="growth-{{ $world->id }}" name="abandoned_speed" type="number" inputmode="decimal" min="0" max="100" step="0.01" value="{{ $world->abandoned_speed }}" required></div>
                        <div class="field"><label for="barbarians-{{ $world->id }}">Barbarendörfer je Spieler</label><input id="barbarians-{{ $world->id }}" name="abandoned_per_player" type="number" inputmode="numeric" min="0" max="100" value="{{ $world->abandoned_per_player }}" required><p class="hint">Zählt für alle Spieler der Welt. Fehlende Dörfer entstehen nach und nach, überzählige bleiben stehen.</p></div>
                        <div class="field"><label for="limit-{{ $world->id }}">Spielerlimit</label><input id="limit-{{ $world->id }}" name="max_players" type="number" inputmode="numeric" min="1" max="100000" value="{{ $world->max_players }}"><p class="hint">Leer = unbegrenzt. Wer schon dabei ist, bleibt es auch bei einem kleineren Limit.</p></div>
                        <label class="check"><input type="checkbox" name="is_open" value="1" @checked($world->is_open)> Neue Spieler dürfen beitreten</label>
                        <button class="button" type="submit">Speichern</button>
                    </form>
                </details>
                @endif
                @if ($worlds->count() > 1)
                    <details>
                        <summary>Welt löschen</summary>
                        <p>Alle Dörfer, Truppen, Stämme und Berichte dieser Welt verschwinden für immer. Betroffene Spieler: {{ Format::number($world->players_count) }}. Konten und Nachrichten bleiben.</p>
                        <form method="post" action="{{ route('admin.worlds.destroy', $world->id) }}">
                            @csrf
                            <div class="field"><label for="confirm-{{ $world->id }}">Tippe zur Bestätigung „{{ $world->name }}“ ein</label><input id="confirm-{{ $world->id }}" name="confirm" autocomplete="off" required></div>
                            <button class="button danger" type="submit">Endgültig löschen</button>
                        </form>
                    </details>
                @else
                    <p class="hint">Die letzte Welt lässt sich nicht löschen. Lege zuerst eine neue an.</p>
                @endif
            </section>
        @endforeach
    </div>
</x-layout>
