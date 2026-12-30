<x-layout :title="$thread->title">
    <div class="village-head">
        <h1>{{ $thread->title }}</h1>
        <p><a href="{{ route('forum') }}">Alle Themen</a></p>
    </div>
    <div class="stack">
        <section class="card">
            @foreach ($posts as $post)
                <article class="post">
                    <header><strong><x-player :user="$post->user" /></strong><small><x-when :time="$post->created_at" /></small></header>
                    @if ($post->isRemoved())
                        <p class="hint">Von der Spielleitung gelöscht.</p>
                    @else
                        <div class="text">{{ $post->body }}</div>
                    @endif
                    @if ($post->user_id !== null && $post->user_id !== $me->user_id && ! $post->isRemoved())
                        <small><a href="{{ route('content-report', ['beitrag', $post->id]) }}">Melden</a></small>
                    @endif
                    @if ($post->id !== $first && ($post->user_id === $me->user_id || $me->role->canManage()))
                        <form method="post" action="{{ route('forum.posts.destroy', [$thread->id, $post->id]) }}">@csrf<button class="linkbutton" type="submit">Beitrag löschen</button></form>
                    @endif
                </article>
            @endforeach
            <x-pager :pages="$posts" back="Frühere Beiträge" next="Spätere Beiträge" />
        </section>

        @if ($thread->closed)
            <p class="notice full">Dieses Thema ist geschlossen.</p>
        @else
            <section class="card">
                <form method="post" action="{{ route('forum.reply', $thread->id) }}">
                    @csrf
                    <x-textarea name="body" label="Antwort" required />
                    <button class="button" type="submit">Antworten</button>
                </form>
            </section>
        @endif

        @if ($me->role->canManage())
            <div class="inline">
                <form method="post" action="{{ route('forum.pin', $thread->id) }}">@csrf<button class="button secondary" type="submit">{{ $thread->pinned ? 'Lösen' : 'Anpinnen' }}</button></form>
                <form method="post" action="{{ route('forum.close', $thread->id) }}">@csrf<button class="button secondary" type="submit">{{ $thread->closed ? 'Öffnen' : 'Schließen' }}</button></form>
                <form method="post" action="{{ route('forum.destroy', $thread->id) }}">@csrf<button class="button secondary" type="submit">Thema löschen</button></form>
            </div>
        @endif
    </div>
</x-layout>
