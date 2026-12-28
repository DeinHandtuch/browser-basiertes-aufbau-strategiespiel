<x-layout title="Neue Nachricht">
    <section class="card report">
        <h1>Neue Nachricht</h1>
        <form method="post" action="{{ route('messages.store') }}">
            @csrf
            <x-field name="to" label="An" :value="$to" maxlength="500" hint="Mehrere Spielernamen mit Komma trennen" required />
            <x-field name="subject" label="Betreff" maxlength="80" required />
            <x-textarea name="body" label="Nachricht" required />
            <button class="button" type="submit">Senden</button>
        </form>
    </section>
</x-layout>
