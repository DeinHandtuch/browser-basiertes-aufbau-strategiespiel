@use(App\Enums\TribeRole)
@use(App\Support\Format)
<x-layout :title="$tribe->name">
    <div class="village-head">
        <h1>{{ $tribe->name }} [{{ $tribe->tag }}]</h1>
        @if ($rank)
            <p>Platz {{ $rank->place }} · {{ Format::number($rank->points) }} Punkte · {{ $rank->villages }} {{ $rank->villages == 1 ? 'Dorf' : 'Dörfer' }}</p>
        @endif
    </div>
    @if ($me)
        <div class="tabs"><a href="{{ route('forum') }}">Forum öffnen</a></div>
    @endif
    @if ($errors->has('role') || $errors->has('confirm'))
        <p class="notice bad" role="alert">{{ $errors->first('role') ?: $errors->first('confirm') }}</p>
    @endif

    <div class="stack">
        @include('tribe.invitations', ['invitations' => $received])

        @if ($tribe->description)
            <section class="card"><h2>Beschreibung</h2><div class="text">{{ $tribe->description }}</div></section>
        @endif

        <section class="card">
            <h2>Mitglieder ({{ $members->count() }} von {{ config('game.social.tribe.max_members') }})</h2>
            <ul class="items">
                @foreach ($members as $member)
                    <li>
                        <div>
                            <x-player :user="$member->user" />
                            <small>{{ $member->role->label() }} · {{ Format::number($points[$member->user_id] ?? 0) }} Punkte</small>
                        </div>
                        @if ($me && $me->user_id !== $member->user_id && ($me->role->canLead() || ($me->role->canManage() && ! $member->role->canManage())))
                            <details >
                                <summary>Verwalten</summary>
                                <div class="inline">
                                    @if ($me->role->canLead())
                                        <form class="inline" method="post" action="{{ route('tribe.role', $member->user_id) }}">
                                            @csrf
                                            <label class="sr-only" for="role-{{ $member->user_id }}">Rolle von {{ $member->user->name }}</label>
                                            <select class="select" id="role-{{ $member->user_id }}" name="role">
                                                @foreach (TribeRole::cases() as $role)
                                                    <option value="{{ $role->value }}" @selected($role === $member->role)>{{ $role->label() }}</option>
                                                @endforeach
                                            </select>
                                            <button class="button secondary" type="submit">Rolle ändern</button>
                                        </form>
                                    @endif
                                    <form method="post" action="{{ route('tribe.remove', $member->user_id) }}">@csrf<button class="button secondary" type="submit">Entfernen</button></form>
                                </div>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($me?->role->canManage())
            <section class="card">
                <h2>Einladen</h2>
                <form method="post" action="{{ route('tribe.invite') }}">
                    @csrf
                    <x-field name="player" label="Spielername" maxlength="50" required />
                    <button class="button" type="submit">Einladen</button>
                </form>
                @if ($invitations->isNotEmpty())
                    <h2 class="spaced">Offene Einladungen</h2>
                    <ul class="items">
                        @foreach ($invitations as $invitation)
                            <li>
                                <div><x-player :user="$invitation->user" /></div>
                                <form method="post" action="{{ route('tribe.revoke', $invitation->id) }}">@csrf<button class="button secondary" type="submit">Zurücknehmen</button></form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($me)
            <section class="card">
                <h2>Verwaltung</h2>
                @if ($me->role->canLead())
                    <details @if ($errors->hasAny(['name', 'tag', 'description'])) open @endif>
                        <summary>Profil bearbeiten</summary>
                        <form method="post" action="{{ route('tribe.update') }}">
                            @csrf
                            <x-field name="name" label="Name" :value="$tribe->name" minlength="3" maxlength="30" required />
                            <x-field name="tag" label="Kürzel" :value="$tribe->tag" minlength="2" maxlength="6" required />
                            <x-textarea name="description" label="Beschreibung" :value="$tribe->description" />
                            <button class="button" type="submit">Speichern</button>
                        </form>
                    </details>
                    <details>
                        <summary>Stamm auflösen</summary>
                        <form method="post" action="{{ route('tribe.dissolve') }}">
                            @csrf
                            <label class="check"><input type="checkbox" name="confirm" value="1" required> Stamm und Forum endgültig löschen</label>
                            <button class="button" type="submit">Auflösen</button>
                        </form>
                    </details>
                @endif
                <details>
                    <summary>Stamm verlassen</summary>
                    @if ($members->count() === 1)
                        <p>Du bist das letzte Mitglied. Mit dir verschwinden auch Stamm und Forum.</p>
                    @endif
                    <form method="post" action="{{ route('tribe.leave') }}">@csrf<button class="button" type="submit">Verlassen</button></form>
                </details>
            </section>
        @endif
    </div>
</x-layout>
