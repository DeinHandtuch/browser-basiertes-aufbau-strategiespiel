<x-layout title="Forum">
    <div class="village-head">
        <h1>Forum von {{ $tribe->name }}</h1>
        <p><a href="{{ route('tribe') }}">Zum Stamm</a></p>
    </div>
    <div class="tabs"><a href="{{ route('forum.create') }}">Neues Thema</a></div>
    <section class="card">
        @if ($threads->isEmpty())
            <p>Hier gibt es noch keine Themen.</p>
        @else
            <ul class="reports">
                @foreach ($threads as $thread)
                    @php($unread = $thread->last_post_id > ($read[$thread->id] ?? 0))
                    <li>
                        <a href="{{ route('forum.show', $thread->id) }}" @class(['unread' => $unread])>
                            <span>{{ $thread->title }}@if ($unread) <em>neu</em>@endif</span>
                            <small>
                                {{ $thread->pinned ? 'Angepinnt · ' : '' }}{{ $thread->closed ? 'Geschlossen · ' : '' }}{{ $thread->posts_count }} {{ $thread->posts_count === 1 ? 'Beitrag' : 'Beiträge' }}
                                @if ($thread->lastPost) · zuletzt {{ $thread->lastPost->user->name ?? 'Ehemaliger Spieler' }}, <x-when :time="$thread->lastPost->created_at" /> @endif
                            </small>
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-pager :pages="$threads" back="Neuere" next="Ältere" />
        @endif
    </section>
</x-layout>
