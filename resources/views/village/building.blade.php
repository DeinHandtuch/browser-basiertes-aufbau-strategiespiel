@use(App\Enums\Building)
@use(App\Enums\Resource)
@use(App\Support\Format)
@php
    $building = $row['building'];
    $level = $row['level'];
    $stage = max(1, (int) ceil(3 * $level / $building->maxLevel()));
@endphp
<x-layout :title="$building->label()" script>
    <div class="village-head centered">
        <h1>{{ $building->label() }}</h1>
        <x-village-nav :village="$village" route="village.building" :extra="[$building]"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
        <p data-live="head"><x-attacks :count="$attacks" :village="$attackedVillage" /> <x-population :used="$population" :capacity="$populationCapacity" :village="$village" /></p>
    </div>

    <x-resource-bar :resources="$resources" :capacity="$capacity" />

    <div class="columns">
        <div class="stack">
            <section class="card">
                <div class="building-intro">
                    <svg @class(['portrait', 'faded' => $level === 0]) viewBox="-75 -105 150 130" aria-hidden="true">@include('village.art')</svg>
                    <div>
                        <strong>{{ $level > 0 ? "Stufe {$level} von {$building->maxLevel()}" : 'Nicht gebaut' }}</strong>
                        <p>{{ $building->description() }}</p>
                        @if ($level > 0 && $recruitable)
                            <a class="button secondary" href="{{ route('troops.show', $village->id) }}">Zu den Truppen</a>
                        @elseif ($level > 0 && $building === Building::Market)
                            <a class="button secondary" href="{{ route('market.show', $village->id) }}">Zum Handel</a>
                        @endif
                    </div>
                </div>
                @foreach ($orders as $order)
                    <p class="notice full spaced">Ausbau auf Stufe {{ $order->target_level }} fertig in <span data-countdown="{{ $order->finishes_at->getTimestampMs() - $now->getTimestampMs() }}" data-done="gleich" data-reload>{{ Format::duration($order->finishes_at->getTimestampMs() - $now->getTimestampMs()) }}</span></p>
                @endforeach
            </section>

            @if ($training->isNotEmpty())
                <section class="card">
                    <h2>In Ausbildung</h2>
                    @include('troops.training')
                </section>
            @endif
            @if ($level > 0 && $recruitable)
                <section class="card">
                    <h2>Truppen ausbilden</h2>
                    @include('troops.recruit', ['rows' => $recruitable])
                </section>
            @endif

            @if ($building === Building::Headquarters)
                @include('village.construction')
            @else
                <section class="card">
                    <h2>{{ $row['cost'] ? "Ausbau auf Stufe {$row['next']}" : 'Ausbau' }}</h2>
                    @include('village.upgrade', ['link' => true])
                </section>
            @endif

            @if ($steps)
                <section class="card">
                    <h2>Kommende Stufen</h2>
                    <table class="steps">
                        <thead>
                            <tr>
                                <th scope="col">Stufe</th>
                                @foreach (Resource::cases() as $resource) <th scope="col">{{ $resource->label() }}</th> @endforeach
                                <th scope="col">Bauzeit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($steps as $step)
                                <tr>
                                    <th scope="row">{{ $step['level'] }}</th>
                                    @foreach (Resource::cases() as $resource) <td>{{ Format::number($step['cost'][$resource->value]) }}</td> @endforeach
                                    <td>{{ Format::duration($step['duration']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="hint">Ein höheres Hauptgebäude verkürzt die Bauzeiten.</p>
                </section>
            @endif
        </div>

        <div class="stack">
            <section class="card">
                <h2>Wirkung</h2>
                <table class="effects">
                    <thead><tr><th scope="col"><span class="sr-only">Wirkung</span></th><th scope="col">Jetzt</th>@if ($row['cost'])<th scope="col">Stufe {{ $row['next'] }}</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($effects as $effect)
                            <tr><th scope="row">{{ $effect['label'] }}</th><td>{{ $effect['now'] }}</td>@if ($row['cost'])<td><strong>{{ $effect['next'] }}</strong></td>@endif</tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @if ($requirements || $unlocks)
                <section class="card">
                    @if ($requirements)
                        <h2>Voraussetzungen</h2>
                        <dl class="facts">
                            @foreach ($requirements as $need)
                                <div><dt><a href="{{ route('village.building', [$village->id, $need['building']]) }}">{{ $need['building']->label() }}</a> Stufe {{ $need['level'] }}</dt><dd>{{ $need['met'] ? 'Erfüllt' : 'Fehlt noch' }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                    @if ($unlocks)
                        <h2>Wird gebraucht für</h2>
                        <dl class="facts">
                            @foreach ($unlocks as $unlock)
                                <div><dt><a href="{{ route('village.building', [$village->id, $unlock['building']]) }}">{{ $unlock['building']->label() }}</a></dt><dd>ab Stufe {{ $unlock['level'] }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-layout>
