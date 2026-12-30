<x-layout :title="$conversation->subject">
    <div class="village-head">
        <h1>{{ $conversation->subject }}</h1>
        <p>mit @foreach ($others as $other)<x-player :user="$other" />{{ $loop->last ? '' : ', ' }}@endforeach</p>
    </div>
    <div class="stack">
        <section class="card">
            <form method="post" action="{{ route('messages.reply', $conversation->id) }}">
                @csrf
                <x-textarea name="body" label="Antwort" required />
                <button class="button" type="submit">Antworten</button>
            </form>
        </section>
        <section class="card" data-live="messages">
            @foreach ($messages as $message)
                <article @class(['post', 'own' => $message->user_id === auth()->id()])>
                    <header><strong><x-player :user="$message->user" /></strong><small><x-when :time="$message->created_at" /></small></header>
                    @if (in_array($message->user_id, $blockedIds, true))
                        <p class="hint">Diesen Spieler hast du blockiert.</p>
                    @elseif ($message->isRemoved())
                        <p class="hint">Von der Spielleitung gelöscht.</p>
                    @else
                        <div class="text">{{ $message->body }}</div>
                    @endif
                    @if ($message->user_id !== null && $message->user_id !== auth()->id() && ! $message->isRemoved())
                        <small><a href="{{ route('content-report', ['nachricht', $message->id]) }}">Melden</a></small>
                    @endif
                </article>
            @endforeach
            <x-pager :pages="$messages" back="Neuere" next="Ältere" />
        </section>
        <div class="inline">
            <a class="button secondary" href="{{ route('messages') }}">Alle Nachrichten</a>
            <form method="post" action="{{ route('messages.destroy', $conversation->id) }}">@csrf<button class="button secondary" type="submit">Unterhaltung löschen</button></form>
        </div>
    </div>
</x-layout>
