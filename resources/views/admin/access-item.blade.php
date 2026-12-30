<li>
    @if ($pick ?? false) <x-pick :id="$login->id" :label="$login->user->name.', '.$login->ip" /> @endif
    <div>
        @if ($withName ?? false) <a href="{{ route('admin.player', $login->user_id) }}">{{ $login->user->name }}</a> @endif
        <a href="{{ route('admin.access', ['suche' => $login->ip]) }}" title="Alle Spieler mit dieser Adresse">{{ $login->ip }}</a>
        <small>{{ $login->browser()->label() }} · zuletzt <x-when :time="$login->seen_at" /></small>
        <details><summary>Volle Browserkennung</summary><p class="text">{{ $login->agent ?: 'Keine gesendet' }}</p></details>
    </div>
</li>
