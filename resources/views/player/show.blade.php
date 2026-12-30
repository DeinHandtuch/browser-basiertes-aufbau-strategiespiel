@use(App\Support\Format)
<x-layout :title="$player->name">
    <section class="card">
        <div class="profile-head">
            <x-avatar :name="$player->name" :image="$profile?->image" />
            <div>
                <h1>{{ $player->name }}</h1>
                @if ($player->id === auth()->id())
                    <a class="button secondary" href="{{ route('profile') }}">Profil bearbeiten</a>
                @endif
            </div>
        </div>
        @if ($profile?->description)
            <p class="text">{{ $profile->description }}</p>
        @endif
        @if ($victories->isNotEmpty())
            <ul class="medals" aria-label="Siege">
                @foreach ($victories as $victory)
                    <li><strong>Sieger von {{ $victory->world_name }}</strong> <small>{{ $victory->goal->label() }}@if ($victory->tribe_name) mit {{ $victory->winnerName() }}@endif, {{ $victory->won_at->timezone(config('game.world.display_timezone'))->format('d.m.Y') }}</small></li>
                @endforeach
            </ul>
        @endif
        <dl class="facts">
            <div><dt>Stamm</dt><dd>@if ($player->membership) <a href="{{ route('tribe.show', $player->membership->tribe_id) }}">{{ $player->membership->tribe->name }} [{{ $player->membership->tribe->tag }}]</a> @else Keiner @endif</dd></div>
            <div><dt>Platz</dt><dd>{{ $rank->place ?? '–' }}</dd></div>
            <div><dt>Punkte</dt><dd>{{ Format::number($rank->points ?? 0) }}</dd></div>
        </dl>
        @if ($player->isProtected())
            <p class="notice full">Dieser Spieler steht unter Anfängerschutz.</p>
        @endif
        @if ($player->id !== auth()->id())
            <div class="actions">
                <a class="button" href="{{ route('messages.create', ['an' => $player->id]) }}">Nachricht schreiben</a>
                @if ($canInvite)
                    <form method="post" action="{{ route('tribe.invite') }}">
                        @csrf
                        <input type="hidden" name="player" value="{{ $player->name }}">
                        <button class="button secondary" type="submit">In den Stamm einladen</button>
                    </form>
                @endif
                <form method="post" action="{{ route($isBlocked ? 'account.unblock' : 'account.block', $player->id) }}">
                    @csrf
                    <button class="button secondary" type="submit">{{ $isBlocked ? 'Blockierung aufheben' : 'Blockieren' }}</button>
                </form>
                <a class="button secondary" href="{{ route('content-report', ['spieler', $player->id]) }}">Melden</a>
                @if (auth()->user()->role->rank() > 0)
                    <a class="button secondary" href="{{ route('admin.player', $player->id) }}">In der Verwaltung öffnen</a>
                @endif
            </div>
        @endif
        @if ($profile && ($profile->image || $profile->description !== null) && auth()->user()->role->rank() > $player->role->rank())
            <details class="spaced">
                <summary>Profil bereinigen</summary>
                <p class="hint">Nur für die Spielleitung. Gelöschtes lässt sich nicht zurückholen.</p>
                @include('admin.clear-profile')
            </details>
        @endif
        <h2>Dörfer</h2>
        @if ($villages->isEmpty())
            <p>Dieser Spieler hat gerade kein Dorf.</p>
        @else
            <table>
                <thead><tr><th scope="col">Dorf</th><th scope="col">Punkte</th></tr></thead>
                <tbody>
                    @foreach ($villages as $village)
                        <tr><th scope="row"><a href="{{ route('map.village', $village->id) }}">{{ $village->name }}</a><small>{{ $village->x }}|{{ $village->y }}</small></th><td>{{ Format::number($village->points) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-layout>
