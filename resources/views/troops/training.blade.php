{{-- Laufende Ausbildung mit Abbrechen. Braucht $village, $training und $now. --}}
@use(App\Support\Format)
@foreach ($training as $order)
    <div class="order">
        <div>
            <strong><x-unit-icon :unit="$order->unit" />{{ $order->unit->label() }}: {{ Format::number($order->completedAt($now)) }} von {{ Format::number($order->amount) }} fertig</strong>
            <p>{{ $order->unit->building()->label() }} · {{ $order->starts_at->greaterThan($now) ? 'wartet, fertig in' : 'alle fertig in' }} <span data-countdown="{{ $order->finishes_at->getTimestampMs() - $now->getTimestampMs() }}" data-done="gleich" data-reload>{{ Format::duration($order->finishes_at->getTimestampMs() - $now->getTimestampMs()) }}</span></p>
        </div>
        <form method="post" action="{{ route('troops.cancel', [$village->id, $order->id]) }}">
            @csrf
            <button class="button secondary" type="submit" aria-label="Ausbildung abbrechen: {{ $order->unit->label() }}">Abbrechen</button>
        </form>
    </div>
@endforeach
<p class="hint">Beim Abbrechen bleiben fertige Truppen im Dorf. Für den Rest bekommst du {{ config('game.troops.refund_percent') }}&nbsp;% der Kosten zurück, soweit sie ins Lager passen.</p>
