@if ($invitations->isNotEmpty())
    <section class="card">
        <h2>Einladungen an dich</h2>
        <ul class="items">
            @foreach ($invitations as $invitation)
                <li>
                    <div><a href="{{ route('tribe.show', $invitation->tribe_id) }}">{{ $invitation->tribe->name }}</a> [{{ $invitation->tribe->tag }}]</div>
                    <div class="inline">
                        <form method="post" action="{{ route('tribe.accept', $invitation->id) }}">@csrf<button class="button" type="submit">Annehmen</button></form>
                        <form method="post" action="{{ route('tribe.decline', $invitation->id) }}">@csrf<button class="button secondary" type="submit">Ablehnen</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
