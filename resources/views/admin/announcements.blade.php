<x-layout title="Rundmeldungen verwalten">
    @include('admin.nav')
    <div class="stack">
        <section class="card">
            <h2>Neue Rundmeldung</h2>
            <p>Alle Spieler aller Welten sehen sie oben auf der Seite, bis sie auf „Verstanden“ klicken. E-Mails werden nicht verschickt.</p>
            <form method="post" action="{{ route('admin.announcements.store') }}">
                @csrf
                <x-field name="subject" label="Betreff" maxlength="80" required />
                <x-textarea name="body" label="Text" required />
                <button class="button" type="submit">An alle senden</button>
            </form>
        </section>
        <section class="card">
            <h2>Bisherige Rundmeldungen</h2>
            @if ($announcements->isEmpty())
                <p>Noch keine.</p>
            @else
                <ul class="items">
                    @foreach ($announcements as $announcement)
                        <li>
                            <div><strong>{{ $announcement->subject }}</strong><p class="text">{{ $announcement->body }}</p><small><x-when :time="$announcement->created_at" /></small></div>
                            <form method="post" action="{{ route('admin.announcements.destroy', $announcement->id) }}">@csrf<button class="button secondary" type="submit">Zurückziehen</button></form>
                        </li>
                    @endforeach
                </ul>
                <x-pager :pages="$announcements" back="Neuere" next="Ältere" />
            @endif
        </section>
    </div>
</x-layout>
