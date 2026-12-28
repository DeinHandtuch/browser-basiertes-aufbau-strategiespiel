@use(App\Enums\UserRole)
@use(App\Moderation\Sanctions)
<x-layout :title="$player->name">
    @include('admin.nav')
    <div class="stack">
        <section class="card">
            <h2>{{ $player->name }}</h2>
            <dl class="facts">
                <div><dt>Rolle</dt><dd>{{ $player->role->label() }}</dd></div>
                @if ($isAdmin)<div><dt>E-Mail</dt><dd>{{ $player->email }}{{ $player->hasVerifiedEmail() ? '' : ' (nicht bestätigt)' }}</dd></div>@endif
                <div><dt>Dabei seit</dt><dd><x-when :time="$player->created_at" /></dd></div>
                <div><dt>Dörfer</dt><dd>{{ $player->all_villages_count }}</dd></div>
                <div><dt>Welten</dt><dd>{{ $worlds->implode(', ') ?: 'Keine' }}</dd></div>
                <div><dt>Stämme</dt><dd>{{ $tribes->implode(', ') ?: 'Keine' }}</dd></div>
                @if ($player->isBanned())
                    <div><dt>Gesperrt</dt><dd>@if (Sanctions::isForever($player->banned_until)) dauerhaft @else bis <x-when :time="$player->banned_until" /> @endif<br>{{ $player->ban_reason }}</dd></div>
                @endif
            </dl>
            <p><a href="{{ route('player', $player->id) }}">Öffentliche Seite</a></p>
        </section>

        @if ($outranks)
            <section class="card" id="sperren">
                @if ($player->isBanned())
                    <h2>Sperre aufheben</h2>
                    <form method="post" action="{{ route('admin.unban', $player->id) }}">@csrf<button class="button" type="submit">Entsperren</button></form>
                @else
                    <h2>Sperren</h2>
                    <form method="post" action="{{ route('admin.ban', $player->id) }}">
                        @csrf
                        <div class="field">
                            <label for="days">Dauer</label>
                            <select id="days" name="days">
                                @foreach (config('game.moderation.ban_days') as $days)
                                    <option value="{{ $days }}">{{ $days === 0 ? 'Dauerhaft' : ($days === 1 ? '1 Tag' : "{$days} Tage") }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-field name="reason" label="Begründung" maxlength="200" hint="Der Spieler sieht sie beim Anmelden." required />
                        <button class="button" type="submit">Sperren</button>
                    </form>
                @endif
                <details class="spaced">
                    <summary>Umbenennen</summary>
                    <form method="post" action="{{ route('admin.rename', $player->id) }}">
                        @csrf
                        <x-field name="name" label="Neuer Name" maxlength="20" required />
                        <button class="button" type="submit">Umbenennen</button>
                    </form>
                </details>
            </section>
        @endif

        @if ($profiles->isNotEmpty())
            <section class="card">
                <h2>Profile</h2>
                <ul class="items">
                    @foreach ($profiles as $profile)
                        <li>
                            <div><strong>{{ $profile->world->name }}</strong>
                                <div class="profile-head"><x-avatar :name="$player->name" :image="$profile->image" /><p class="text">{{ $profile->description }}</p></div>
                            </div>
                            @if ($outranks)
                                <form method="post" action="{{ route('admin.profile.clear', [$player->id, $profile->world_id]) }}">@csrf<button class="button secondary" type="submit">Text und Bild entfernen</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($isAdmin)
            <section class="card">
                <h2>Rolle</h2>
                <form class="inline" method="post" action="{{ route('admin.role', $player->id) }}">
                    @csrf
                    <label class="sr-only" for="role">Rolle</label>
                    <select class="select" id="role" name="role">
                        @foreach (UserRole::cases() as $role)<option value="{{ $role->value }}" @selected($role === $player->role)>{{ $role->label() }}</option>@endforeach
                    </select>
                    <button class="button secondary" type="submit">Ändern</button>
                </form>
            </section>
        @endif

        @if ($logins->isNotEmpty())
            <section class="card"><h2>IP-Adressen und Browser</h2><ul class="items">@foreach ($logins as $login) @include('admin.access-item') @endforeach</ul></section>
        @endif
        @if ($flags->isNotEmpty())
            <section class="card"><h2>Hinweise auf Mehrfachkonten</h2><ul class="items">@foreach ($flags as $flag) @include('admin.flag-item') @endforeach</ul></section>
        @endif
        @if ($reports->isNotEmpty())
            <section class="card"><h2>Meldungen</h2><ul class="items">@foreach ($reports as $report) @include('admin.report-item') @endforeach</ul></section>
        @endif
        @if ($actions->isNotEmpty())
            <section class="card"><h2>Bisherige Eingriffe</h2><ul class="items">@foreach ($actions as $action) @include('admin.action-item') @endforeach</ul></section>
        @endif
    </div>
</x-layout>
