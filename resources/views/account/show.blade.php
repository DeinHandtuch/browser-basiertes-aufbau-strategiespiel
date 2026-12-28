<x-layout title="Konto">
    <h1>Konto</h1>
    <div class="stack">
        <section class="card">
            <dl class="facts">
                <div><dt>Spielername</dt><dd>{{ $user->name }}</dd></div>
                <div><dt>E-Mail-Adresse</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Dabei seit</dt><dd>{{ $user->created_at->timezone(config('game.world.display_timezone'))->format('d.m.Y') }}</dd></div>
            </dl>
            @if (request()->attributes->get('inWorld'))
                <a class="button secondary" href="{{ route('profile') }}">Profil in {{ app(App\Game\Worlds::class)->current()->name }} bearbeiten</a>
            @endif
        </section>
        @if ($blocked->isNotEmpty())
            <section class="card">
                <h2>Blockierte Spieler</h2>
                <ul class="items">
                    @foreach ($blocked as $player)
                        <li>
                            <div>{{ $player->name }}</div>
                            <form method="post" action="{{ route('account.unblock', $player->id) }}">@csrf<button class="button secondary" type="submit">Freigeben</button></form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        <section class="card">
            <h2>Konto löschen</h2>
            <p>Dein Konto wird endgültig gelöscht. Deine Dörfer bleiben als verlassene Dörfer auf der Karte, deine Nachrichten und Beiträge ohne deinen Namen bei den anderen.</p>
            <details @if ($errors->has('password')) open @endif>
                <summary>Ich möchte mein Konto löschen</summary>
                <form method="post" action="{{ route('account.destroy') }}">
                    @csrf
                    <x-field name="password" label="Passwort zur Bestätigung" type="password" autocomplete="current-password" required />
                    <button class="button" type="submit">Endgültig löschen</button>
                </form>
            </details>
        </section>
    </div>
</x-layout>
