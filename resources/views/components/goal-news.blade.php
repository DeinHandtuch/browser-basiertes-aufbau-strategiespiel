@props(['world'])
@use(App\Enums\WorldGoal)
@use(App\Support\Format)
{{-- Steht auf allen Seiten der Welt, sobald eine Entscheidung nahe oder gefallen ist. --}}
@if ($world->isFinished())
    <p class="notice full goal">Diese Welt ist entschieden. {{ $world->victory ? "Gewonnen hat {$world->victory->winnerName()}." : 'Es gibt keinen Sieger.' }} Du kannst dir alles noch ansehen, aber nichts mehr ändern.</p>
@elseif ($world->leader_id !== null)
    @php($left = max(0, (int) now()->diffInMilliseconds($world->victoryAt())))
    <p class="notice full goal"><strong>{{ $world->leaderName() }}</strong> hält {{ Format::decimal($world->leader_share) }} % aller Spielerdörfer und gewinnt diese Welt in <span data-countdown="{{ $left }}" data-done="wenigen Sekunden">{{ Format::duration($left) }}</span> Stunden: <x-when :time="$world->victoryAt()" />@unless (request()->routeIs('worlds.show')) (<a href="{{ route('worlds.show', $world->id) }}">Regeln</a>)@endunless</p>
@elseif ($world->goal === WorldGoal::Round && now()->diffInHours($world->goal_ends_at) < 72)
    <p class="notice full goal">Diese Welt endet am <x-when :time="$world->goal_ends_at" /> und {{ $world->tribeWins() ? 'der Stamm' : 'der Spieler' }} mit den meisten Punkten gewinnt.@unless (request()->routeIs('worlds.show')) <a href="{{ route('worlds.show', $world->id) }}">Regeln</a>@endunless</p>
@endif
