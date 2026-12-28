{{-- Bauschleife und Bauliste, nur im Hauptgebäude. --}}
@use(App\Support\Format)
<section class="card">
    <h2>Bauschleife ({{ $queue->count() }} von {{ $queueSize }})</h2>
    @forelse ($queue as $order)
        <div class="order">
            <div>
                <strong>{{ $order->building->label() }}, Stufe {{ $order->target_level }}</strong>
                <p>
                    Fertig in
                    <span data-countdown="{{ $order->finishes_at->getTimestampMs() - $now->getTimestampMs() }}" data-done="gleich" data-reload>{{ Format::duration($order->finishes_at->getTimestampMs() - $now->getTimestampMs()) }}</span>
                </p>
            </div>
            <div class="order-actions">
            @include('village.finish')
            @if ($loop->last)
                <form method="post" action="{{ route('construction.cancel', [$village->id, $order->id]) }}">
                    @csrf
                    <button class="button secondary" type="submit" aria-describedby="refund-hint">Abbrechen</button>
                </form>
            @endif
            </div>
        </div>
        @if ($loop->last)
            @if (config('game.construction.instant_finish_seconds') > 0)
                <p class="hint">Ab {{ intdiv(config('game.construction.instant_finish_seconds'), 60) }} Minuten Restzeit kannst du einen Auftrag kostenlos sofort beenden.</p>
            @endif
            <p class="hint" id="refund-hint">Beim Abbrechen bekommst du {{ $refundPercent }} % der Kosten zurück, soweit sie ins Lager passen.</p>
        @endif
    @empty
        <p class="hint">Gerade wird nichts gebaut.</p>
    @endforelse
</section>

<section class="card">
    <h2>Gebäude ausbauen</h2>
    <ul class="buildings">
        @foreach ($buildings as $row)
            <li id="gebaeude-{{ $row['building']->value }}">
                <div class="building-head">
                    <strong><a href="{{ route('village.building', [$village->id, $row['building']]) }}">{{ $row['building']->label() }}</a></strong>
                    <span @class(['level', 'none' => $row['level'] === 0])>{{ $row['level'] > 0 ? "Stufe {$row['level']}" : 'Nicht gebaut' }}</span>
                </div>
                <p>{{ $row['building']->description() }}</p>
                @include('village.upgrade')
            </li>
        @endforeach
    </ul>
    @if ($complete)
        <p class="hint">Vollständig ausgebaut: {{ implode(', ', array_map(fn ($building): string => $building->label(), $complete)) }}.</p>
    @endif
</section>
