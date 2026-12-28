<x-layout title="Zugriffe">
    @include('admin.nav')
    <p>Von welcher IP-Adresse und mit welchem Browser jemand gespielt hat, je Tag ein Eintrag. Nach {{ config('game.moderation.login_days') }} Tagen wird er gelöscht. Eine gemeinsame Adresse beweist nichts: Familien, Schulen und Mobilfunk teilen sich oft eine.</p>
    <form class="inline" method="get" action="{{ route('admin.access') }}">
        <div class="field"><label for="suche">Name oder IP-Adresse beginnt mit</label><input id="suche" name="suche" value="{{ $search }}" maxlength="100"></div>
        <button class="button secondary" type="submit">Suchen</button>
    </form>
    <section class="card spaced">
        @if ($logins->isEmpty())
            <p>Keine Einträge gefunden.</p>
        @else
            <ul class="items">
                @foreach ($logins as $login) @include('admin.access-item', ['withName' => true]) @endforeach
            </ul>
            <x-pager :pages="$logins" />
        @endif
    </section>
    @if (config('game.moderation.visitors.enabled'))
        <p class="hint">Alle Besucher, auch ohne Konto, stehen in Tabellen im Ordner „besucher“ des Spiels.</p>
    @endif
</x-layout>
