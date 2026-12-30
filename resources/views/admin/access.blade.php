<x-layout title="Zugriffe" script="select">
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
            <x-selection :action="route('admin.access.destroy')" :newest="$newest" :fields="$search !== '' ? ['suche' => $search] : []" :more="$logins->hasPages()" :hint="$search !== '' ? 'Löscht alle Treffer dieser Suche.' : 'Löscht alle Einträge, auch die auf den anderen Seiten.'">
                <ul class="items">
                    @foreach ($logins as $login) @include('admin.access-item', ['withName' => true, 'pick' => true]) @endforeach
                </ul>
                <x-pager :pages="$logins" />
            </x-selection>
            <p class="hint">Wer gerade spielt, bekommt nach wenigen Minuten einen neuen Eintrag. Gelöschte Einträge fehlen auch bei der Suche nach Mehrfachkonten.</p>
        @endif
    </section>
    @if (config('game.moderation.visitors.enabled'))
        <p class="hint">Alle Besucher, auch ohne Konto, stehen in Tabellen im Ordner „besucher“ des Spiels.</p>
    @endif
</x-layout>
