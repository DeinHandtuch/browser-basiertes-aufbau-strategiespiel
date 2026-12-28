<x-layout title="Melden">
    <section class="card report">
        <h1>{{ $type->label() }} melden</h1>
        <p>Von <strong>{{ $author->name }}</strong>. Die Spielleitung bekommt {{ $content === null ? 'deine Begründung' : 'den Text und deine Begründung' }} zu sehen.</p>
        @if ($content !== null)
            <div class="quote">{{ $content }}</div>
        @endif
        <form method="post" action="{{ route('content-report', [$type->value, $id]) }}">
            @csrf
            <x-field name="reason" label="Was ist das Problem?" maxlength="500" required />
            <button class="button" type="submit">Melden</button>
        </form>
        <p class="hint">Willst du nur nichts mehr von diesem Spieler lesen, reicht es, ihn auf seiner Seite zu blockieren.</p>
    </section>
</x-layout>
