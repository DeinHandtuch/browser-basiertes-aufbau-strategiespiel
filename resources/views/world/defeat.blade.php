@use(App\Support\Format)
<x-layout title="Game Over">
    <section class="card defeat">
        <img src="/img/defeat.svg" alt="" width="260" height="169">
        <h1>Game Over</h1>
        @if ($last)
            <p>Dein letztes Dorf <strong>{{ $last->data['defender']['village'] }}</strong> ({{ $last->data['defender']['x'] }}|{{ $last->data['defender']['y'] }}) in {{ $world->name }} ist gefallen.
                Am <x-when :time="$last->occurred_at" /> hat <strong>{{ $last->data['attacker']['user'] }}</strong> es erobert.</p>
        @else
            <p>Du hast in {{ $world->name }} kein Dorf mehr.</p>
        @endif
        <p>Wie soll es weitergehen?</p>
        <div class="choices">
            <form method="post" action="{{ route('defeat.restart', $world->id) }}">
                @csrf
                <button class="button" type="submit">Von vorne starten</button>
                <p class="hint">Du bekommst ein neues Dorf an einem anderen Ort{{ $world->protection_hours > 0 ? ' und '.Format::factor($world->protection_hours).' Stunden Anfängerschutz' : '' }}.{{ $tribe ? " Du bleibst im Stamm {$tribe->name}." : '' }}</p>
            </form>
            <form method="post" action="{{ route('defeat.leave', $world->id) }}">
                @csrf
                <button class="button secondary" type="submit">Welt verlassen</button>
                <p class="hint">Du hast dann kein Dorf mehr in dieser Welt.{{ $tribe ? " Du verlässt auch den Stamm {$tribe->name}." : '' }} {{ $world->is_open ? 'Später kannst du neu beitreten, solange die Welt offen ist und Platz hat.' : 'Zurück kannst du nicht: Die Welt nimmt keine neuen Spieler auf.' }}</p>
            </form>
        </div>
        <p class="hint">Deine anderen Welten, dein Konto und deine Nachrichten bleiben, wie sie sind. <a href="{{ route('home') }}">Später entscheiden</a></p>
    </section>
</x-layout>
