{{-- $key unterscheidet mehrere Formulare auf derselben Seite. --}}
@use(App\Enums\WorldGoal)
@php($sent = old('goal_form') === (string) $key)
@php($value = fn (string $name, mixed $default = '') => $sent && is_string(old($name)) ? old($name) : $default)
@php($rules = config('game.victory'))
@php($field = fn (string $name, string $label, float $default, float $min, float $max, float|int $step, string $hint = '') => compact('name', 'label', 'default', 'min', 'max', 'step', 'hint'))
@php($dominance = fn (string $goal, array $hold) => [
    $field("{$goal}_percent", 'Anteil der Spielerdörfer in Prozent', $rules[$goal]['percent'], 1, 100, 1, 'Barbarendörfer zählen nicht mit.'),
    $hold,
    $field("{$goal}_min_days", 'Zählt frühestens nach so vielen Tagen', $rules[$goal]['min_days'], 0, 3650, 0.01, 'Ab jetzt gerechnet. Am Anfang hätte sonst der erste Spieler sofort 100 %.'),
    $field("{$goal}_min_villages", 'Zählt erst ab so vielen Spielerdörfern', $rules[$goal]['min_villages'], 1, 100000, 1),
])
<input type="hidden" name="goal_form" value="{{ $key }}">
<div class="field">
    <label for="goal-{{ $key }}">Siegziel</label>
    <select id="goal-{{ $key }}" name="goal" required data-goal>
        <option value="">Bitte wählen</option>
        @foreach (WorldGoal::cases() as $goal)
            @continue($goal === WorldGoal::None && ! ($allowNone ?? false))
            <option value="{{ $goal->value }}" @selected($value('goal') === $goal->value)>{{ $goal->label() }}</option>
        @endforeach
    </select>
    @if ($sent && $errors->has('goal')) <p class="error">{{ $errors->first('goal') }}</p> @endif
    <p class="hint">Steht danach fest. Alle Zeiten sind echte Zeit, egal wie schnell die Welt läuft.</p>
</div>
@foreach ([
    [WorldGoal::Tribe, $dominance('tribe', $field('tribe_hold', 'So viele Tage halten', $rules['tribe']['hold_days'], 0.01, 365, 0.01))],
    [WorldGoal::Player, $dominance('player', $field('player_hold', 'So viele Stunden halten', $rules['player']['hold_hours'], 0.1, 8760, 0.01))],
    [WorldGoal::Round, [$field('round_days', 'Dauer in Tagen', $rules['round']['days'], 0.01, 3650, 0.01, 'Ab jetzt gerechnet.')]],
] as [$goal, $fields])
    <fieldset class="goal-options" data-goal-options="{{ $goal->value }}">
        <legend>{{ $goal->label() }}</legend>
        <p class="hint">{{ $goal->summary() }}</p>
        @foreach ($fields as $f)
            <div class="field">
                <label for="{{ $f['name'] }}-{{ $key }}">{{ $f['label'] }}</label>
                <input id="{{ $f['name'] }}-{{ $key }}" name="{{ $f['name'] }}" type="number" inputmode="{{ $f['step'] === 1 ? 'numeric' : 'decimal' }}" min="{{ $f['min'] }}" max="{{ $f['max'] }}" step="{{ $f['step'] }}" value="{{ $value($f['name'], $f['default']) }}">
                @if ($sent && $errors->has($f['name'])) <p class="error">{{ $errors->first($f['name']) }}</p> @elseif ($f['hint']) <p class="hint">{{ $f['hint'] }}</p> @endif
            </div>
        @endforeach
        @if ($goal === WorldGoal::Round)
            <div class="field">
                <label for="round_winner-{{ $key }}">Es gewinnt</label>
                <select id="round_winner-{{ $key }}" name="round_winner">
                    <option value="player">der Spieler mit den meisten Punkten</option>
                    <option value="tribe" @selected($value('round_winner') === 'tribe')>der Stamm mit den meisten Punkten</option>
                </select>
                @if ($sent && $errors->has('round_winner')) <p class="error">{{ $errors->first('round_winner') }}</p> @endif
            </div>
        @endif
    </fieldset>
@endforeach
