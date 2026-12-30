@use(App\Support\Format)
<x-layout title="Deine Dörfer">
    <div class="village-head">
        <h1>Deine Dörfer</h1>
        <p>{{ $rows->count() }} {{ $rows->count() === 1 ? 'Dorf' : 'Dörfer' }} · {{ Format::number($rows->sum(fn ($row) => $row['village']->points)) }} Punkte · <x-population :used="$rows->sum('population')" /></p>
    </div>
    @if (auth()->user()->role === App\Enums\UserRole::Admin)
        <form class="card test-village" method="post" action="{{ route('villages.test') }}">
            @csrf
            <button class="button secondary" type="submit">Testdorf anlegen</button>
            <p class="hint">Nur für Admins: ein neues, voll ausgebautes Dorf mit vollem Lager. Es zählt in dieser Welt ganz normal mit, auch für Rangliste und Siegziel.</p>
        </form>
    @endif
    <ul class="village-list" data-live="villages">
        @foreach ($rows as $row)
            @php($village = $row['village'])
            <li @class(['card', 'current' => $village->is($current)])>
                <h2><a href="{{ route('village.show', $village->id) }}">{{ $village->name }}</a> <small>{{ $village->x }}|{{ $village->y }}</small></h2>
                @if ($row['attacks'])
                    <p class="notice full bad">{{ $row['attacks'] === 1 ? 'Ein Angriff ist' : "{$row['attacks']} Angriffe sind" }} auf dem Weg hierher.</p>
                @endif
                <p>{{ Format::number($village->points) }} Punkte · <x-attacks :count="$row['attacks']" :village="$village->id" /> <x-population :used="$row['population']" :capacity="$row['populationCapacity']" :village="$village" /></p>
                <ul class="cost" aria-label="Rohstoffe">
                    @foreach ($row['resources'] as $resource)
                        <li @class(['is-full' => $resource['msUntilFull'] === 0])><img src="/img/{{ $resource['key'] }}.svg" alt="{{ $resource['label'] }}" width="18" height="18">{{ Format::number(intdiv($resource['milli'], 1000)) }}</li>
                    @endforeach
                </ul>
                <p class="hint">{{ $row['building'] ? "Baut: {$row['building']}" : 'Hier wird gerade nichts gebaut.' }}</p>
                <div class="actions">
                    <a class="button" href="{{ route('village.show', $village->id) }}" aria-label="{{ $village->name }} öffnen">Öffnen</a>
                    <a class="button secondary" href="{{ route('troops.show', $village->id) }}" aria-label="Truppen in {{ $village->name }}">Truppen</a>
                    <a class="button secondary" href="{{ route('market.show', $village->id) }}" aria-label="Markt in {{ $village->name }}">Markt</a>
                </div>
            </li>
        @endforeach
    </ul>
</x-layout>
