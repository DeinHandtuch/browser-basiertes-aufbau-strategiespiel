@props(['movements', 'village'])
@use(App\Support\Format)
<div class="live" data-live="movements">
@if ($movements->isNotEmpty())
    <section class="card" id="truppenbewegungen">
        <h2>Truppenbewegungen</h2>
        @foreach ($movements as $movement)
            <div @class(['order', 'danger' => $movement['danger']])>
                <div>
                    <strong>{{ $movement['danger'] ? 'Feindlicher Angriff' : $movement['label'] }}
                        {{ $movement['inbound'] ? 'von' : 'nach' }}
                        <a href="{{ route('map.village', $movement['other']->id) }}">{{ $movement['other']->name }}</a> ({{ $movement['other']->x }}|{{ $movement['other']->y }})</strong>
                    <p>Ankunft in <span data-countdown="{{ $movement['ms'] }}" data-done="gleich" data-reload>{{ Format::duration($movement['ms']) }}</span></p>
                    @if ($movement['units'])
                        <x-units :amounts="$movement['units']" />
                    @endif
                </div>
                @if ($movement['canRecall'])
                    <form method="post" action="{{ route('movements.recall', [$village->id, $movement['id']]) }}">
                        @csrf
                        <button class="button secondary" type="submit">Zurückrufen</button>
                    </form>
                @endif
            </div>
        @endforeach
    </section>
@endif
</div>
