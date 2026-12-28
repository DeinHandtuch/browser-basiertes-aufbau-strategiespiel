@props(['world'])
@use(App\Enums\WorldGoal)
@use(App\Support\Format)
@if ($world->goal === WorldGoal::None)
    <p>Diese Welt hat kein Siegziel. Sie läuft endlos.</p>
@elseif ($world->goal === WorldGoal::Round)
    <p>{{ $world->tribeWins() ? 'Der Stamm' : 'Der Spieler' }} mit den meisten Punkten am <strong><x-when :time="$world->goal_ends_at" /></strong> gewinnt. Bei Gleichstand zählen die Dörfer, dann wer früher dabei war.</p>
@else
    <p>{{ $world->tribeWins() ? 'Ein Stamm' : 'Ein Spieler' }} gewinnt, wenn ihm mindestens <strong>{{ $world->goal_percent }} % aller Spielerdörfer</strong> und mehr als jedem anderen gehören und er das <strong>{{ Format::hours($world->goal_hold_hours) }} lang</strong> hält. Fällt er darunter, beginnt die Zeit von vorn.</p>
    <p>Das zählt ab dem <x-when :time="$world->goal_starts_at" /> und sobald es {{ Format::number($world->goal_min_villages) }} Spielerdörfer gibt. Barbarendörfer zählen nicht mit.</p>
@endif
@if ($world->tribeWins())
    <p class="hint">Es gewinnt, wer seit mindestens {{ Format::hours(round($world->latecomerSeconds() / 3600, 1)) }} im Stamm ist.</p>
@endif
