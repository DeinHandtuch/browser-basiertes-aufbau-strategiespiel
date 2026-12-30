<x-layout title="Nachrichten">
    <h1>Nachrichten</h1>
    <div class="tabs"><a href="{{ route('messages.create') }}">Neue Nachricht</a></div>
    <section class="card" data-live="conversations">
        @if ($entries->isEmpty())
            <p>Du hast keine Nachrichten.</p>
        @else
            <ul class="reports">
                @foreach ($entries as $entry)
                    @php($conversation = $entry->conversation)
                    @php($unread = $conversation->last_message_id > $entry->read_message_id)
                    <li>
                        <a href="{{ route('messages.show', $conversation->id) }}" @class(['unread' => $unread])>
                            <span>{{ $conversation->subject }}@if ($unread) <em>neu</em>@endif</span>
                            <small>mit {{ $conversation->participants->where('user_id', '<>', $entry->user_id)->pluck('user.name')->implode(', ') ?: 'niemandem' }} · <x-when :time="$conversation->lastMessage->created_at" /></small>
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-pager :pages="$entries" back="Neuere" next="Ältere" />
        @endif
    </section>
</x-layout>
