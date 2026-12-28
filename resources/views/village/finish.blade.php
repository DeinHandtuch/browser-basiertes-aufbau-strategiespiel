{{-- Kurz vor Schluss darf ein Auftrag sofort fertig werden. Braucht $order, $village und $now. --}}
@php($wait = $order->finishes_at->getTimestampMs() - $now->getTimestampMs() - config('game.construction.instant_finish_seconds') * 1000)
@if (config('game.construction.instant_finish_seconds') > 0)
    <form method="post" action="{{ route('construction.finish', [$village->id, $order->id]) }}">
        @csrf
        <button class="button" type="submit" aria-label="{{ $order->building->label() }}, Stufe {{ $order->target_level }} sofort fertigstellen" @if ($wait > 0) disabled data-enable-after="{{ $wait }}" title="Geht ab {{ intdiv(config('game.construction.instant_finish_seconds'), 60) }} Minuten Restzeit" @endif>Sofort fertig</button>
    </form>
@endif
