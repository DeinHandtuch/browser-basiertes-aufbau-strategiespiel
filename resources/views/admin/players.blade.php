@use(App\Enums\UserRole)
<x-layout title="Spieler">
    @include('admin.nav')
    <p>Sperre oder entsperre einen Spieler hier in der Liste. Gesperrte Spieler werden sofort abgemeldet.</p>
    <form class="inline" method="get" action="{{ route('admin.players') }}">
        <div class="field"><label for="suche">Name{{ auth()->user()->role === UserRole::Admin ? ' oder E-Mail' : '' }} beginnt mit</label><input id="suche" name="suche" value="{{ $search }}" maxlength="100"></div>
        <label class="check"><input type="checkbox" name="gesperrt" value="1" @checked($onlyBanned)> Nur gesperrte</label>
        <button class="button secondary" type="submit">Suchen</button>
    </form>
    <section class="card spaced">
        @if ($players->isEmpty())
            <p>Niemand gefunden.</p>
        @else
            <ul class="items">
                @foreach ($players as $player)
                    <li>
                        <div>
                            <a href="{{ route('admin.player', $player->id) }}">{{ $player->name }}</a>
                            @if ($player->isBanned()) <span class="tag">gesperrt</span> @endif
                            <small>{{ $player->role->label() }} · {{ $player->last_active_at ? 'zuletzt aktiv '.$player->last_active_at->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i').' Uhr' : 'nie aktiv' }}</small>
                        </div>
                        @if (auth()->user()->role->rank() > $player->role->rank())
                            <a class="button secondary" href="{{ route('admin.player', $player->id) }}#sperren" aria-label="{{ $player->name }} {{ $player->isBanned() ? 'entsperren' : 'sperren' }}">{{ $player->isBanned() ? 'Entsperren' : 'Sperren' }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            <x-pager :pages="$players" />
        @endif
    </section>
</x-layout>
