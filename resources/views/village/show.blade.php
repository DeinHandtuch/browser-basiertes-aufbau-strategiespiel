@use(App\Enums\Building)
@use(App\Support\Format)
<x-layout :title="$village->name" script>
    <div class="village-head">
        <x-village-nav :village="$village" route="village.show"><h1>{{ $village->name }}</h1></x-village-nav>
        <p data-live="head"><x-attacks :count="$attacks" :village="$attackedVillage" /> <x-population :used="$population" :capacity="$populationCapacity" :village="$village" /></p>
    </div>

    <x-resource-bar :resources="$resources" :capacity="$capacity" />

    @if ($protectedUntil?->isFuture() && ! $user->hidesProtection())
        @include('village.protection')
    @endif

    @if ($loyalty < 100)
        <p class="notice full bad">Die Zustimmung in diesem Dorf liegt nur bei <strong>{{ $loyalty }} von 100</strong>. Fällt sie auf 0, geht es verloren. Sie erholt sich langsam von selbst.</p>
    @endif

    <div class="columns">
        <div class="stack">
            @include('village.scene')

            <x-movements :movements="$movements" :village="$village" />

            <section class="card">
                <h2>Bauschleife ({{ $queue->count() }} von {{ $queueSize }})</h2>
                @forelse ($queue as $order)
                    <div class="order"><p>{{ $order->building->label() }}, Stufe {{ $order->target_level }}: fertig in <span data-countdown="{{ $order->finishes_at->getTimestampMs() - $now->getTimestampMs() }}" data-done="gleich" data-reload>{{ Format::duration($order->finishes_at->getTimestampMs() - $now->getTimestampMs()) }}</span></p>@include('village.finish')</div>
                @empty
                    <p class="hint">Gerade wird nichts gebaut.</p>
                @endforelse
                <a class="button spaced" href="{{ route('village.building', [$village->id, Building::Headquarters]) }}">Im Hauptgebäude bauen</a>
            </section>

            @if ($training->isNotEmpty())
                <section class="card">
                    <h2>In Ausbildung</h2>
                    @include('troops.training')
                </section>
            @endif
        </div>

        <section class="card">
            <h2>Produktion</h2>
            <table data-live="production">
                <thead><tr><th scope="col">Rohstoff</th><th scope="col">Pro Stunde</th><th scope="col">Lager voll in</th></tr></thead>
                <tbody>
                    @foreach ($resources as $resource)
                        <tr>
                            <th scope="row"><span class="with-icon"><img src="/img/{{ $resource['key'] }}.svg" alt="" width="24" height="24">{{ $resource['label'] }}</span></th>
                            <td>{{ Format::number($resource['perHour']) }}</td>
                            <td>
                                @if ($resource['msUntilFull'] === null)
                                    –
                                @else
                                    <span data-countdown="{{ $resource['msUntilFull'] }}" data-done="voll">{{ $resource['msUntilFull'] > 0 ? Format::duration($resource['msUntilFull']) : 'voll' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('village.store')
            <details @if ($errors->has('name')) open @endif>
                <summary>Dorf umbenennen</summary>
                <form method="post" action="{{ route('village.rename', $village->id) }}">
                    @csrf
                    <x-field name="name" label="Neuer Name" hint="3 bis 40 Zeichen, auch Sonderzeichen und Emojis" :value="$village->name" maxlength="40" required />
                    <button class="button" type="submit">Speichern</button>
                </form>
            </details>
        </section>
    </div>
</x-layout>
