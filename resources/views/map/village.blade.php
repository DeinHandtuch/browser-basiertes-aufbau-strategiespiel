@use(App\Support\Format)
<x-layout :title="$village->name">
    <section class="card">
        <h1>{{ $village->name }}</h1>
        <dl class="facts">
            <div><dt>Koordinaten</dt><dd>{{ $village->x }}|{{ $village->y }}</dd></div>
            <div><dt>Besitzer</dt><dd>@if ($owner) <a href="{{ route('player', $owner->id) }}">{{ $owner->name }}</a> @else Niemand @endif</dd></div>
            <div><dt>Punkte</dt><dd>{{ Format::number($village->points) }}</dd></div>
            @if ($distance !== null)
                <div><dt>Entfernung</dt><dd>{{ Format::decimal($distance) }} Felder</dd></div>
            @endif
        </dl>
        @if ($owner?->isProtected())
            <p class="notice full">Dieser Spieler steht noch unter Anfängerschutz.</p>
        @endif
        <div class="actions">
            @if ($own)
                <a class="button" href="{{ route('village.show', $village->id) }}">Dorf öffnen</a>
            @endif
            @if (! $village->is($home))
                <a class="button" href="{{ route('movements.create', [$home->id, $village->id]) }}">Truppen senden</a>
            @endif
            @if (! $village->is($home) && $owner)
                <a class="button secondary" href="{{ route('market.show', ['village' => $home->id, 'ziel' => $village->id]) }}#senden">Rohstoffe senden</a>
            @endif
            <a class="button secondary" href="{{ route('map', ['x' => $village->x, 'y' => $village->y]) }}#karte">Auf der Karte zeigen</a>
        </div>
        @if ($otherVillages->isNotEmpty())
            <h2>Weitere Dörfer von {{ $owner->name }}</h2>
            <ul>
                @foreach ($otherVillages as $other)
                    <li><a href="{{ route('map.village', $other->id) }}">{{ $other->name }}</a> ({{ $other->x }}|{{ $other->y }})</li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layout>
