<x-layout title="Neues Thema">
    <section class="card report">
        <h1>Neues Thema</h1>
        <form method="post" action="{{ route('forum.store') }}">
            @csrf
            <x-field name="title" label="Titel" minlength="3" maxlength="80" required />
            <x-textarea name="body" label="Beitrag" required />
            <button class="button" type="submit">Eröffnen</button>
        </form>
    </section>
</x-layout>
