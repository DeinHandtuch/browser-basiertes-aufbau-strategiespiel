<x-layout title="Berichte" script="select">
    <div class="village-head" data-live="reports-head">
        <h1>Berichte</h1>
        @if ($reports->contains(fn ($r) => $r->read_at === null))
            <form method="post" action="{{ route('reports.read') }}">
                @csrf
                <button class="linkbutton" type="submit">Alle als gelesen markieren</button>
            </form>
        @endif
    </div>
    <section class="card" data-live="reports">
        @if ($reports->isEmpty())
            <p>Noch keine Berichte. Sie entstehen, sobald Truppen angreifen oder spionieren.</p>
        @else
            <form id="report-list" data-select method="post" action="{{ route('reports.destroyMany') }}">
                @csrf
                <input type="hidden" name="page" value="{{ $reports->currentPage() }}">
                <div class="report-actions">
                    <label class="check" hidden><input type="checkbox" data-all autocomplete="off"> Alle auf dieser Seite</label>
                    <button class="button secondary" type="submit" data-delete>Auswahl löschen</button>
                </div>
            <ul class="reports">
                @foreach ($reports as $recipient)
                    <li>
                        <label class="pick"><input type="checkbox" name="ids[]" value="{{ $recipient->id }}" autocomplete="off"><span class="sr-only">Auswählen: {{ $recipient->title() }}</span></label>
                        <a href="{{ route('reports.show', $recipient->id) }}" @class(['unread' => $recipient->read_at === null, 'good' => $recipient->good() === true, 'bad' => $recipient->good() === false])>
                            <span>{{ $recipient->title() }}@if ($recipient->read_at === null) <em>neu</em>@endif</span>
                            <small>{{ $recipient->report->occurred_at->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i:s') }} Uhr</small>
                        </a>
                    </li>
                @endforeach
            </ul>
            </form>
        @endif
    </section>
    <div class="live" data-live="reports-more">
    @if ($reports->hasPages())
        <nav class="pager" aria-label="Seiten">
            @if ($reports->previousPageUrl()) <a class="button secondary" href="{{ $reports->previousPageUrl() }}">Neuere</a> @endif
            @if ($reports->nextPageUrl()) <a class="button secondary" href="{{ $reports->nextPageUrl() }}">Ältere</a> @endif
        </nav>
    @endif
    @if ($reports->hasPages())
        <details class="delete-all">
            <summary>Alle Berichte löschen</summary>
            <p>Löscht auch die Berichte auf den anderen Seiten. Das lässt sich nicht rückgängig machen.</p>
            <form method="post" action="{{ route('reports.destroyMany') }}">
                @csrf
                <input type="hidden" name="until" value="{{ $newest }}">
                <button class="button danger" type="submit">Wirklich alle löschen</button>
            </form>
        </details>
    @endif
    </div>
</x-layout>
