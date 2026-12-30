@use(App\Enums\Resource)
@use(App\Support\Format)
<x-layout title="Markt" script>
    <div class="village-head centered">
        <h1>Markt</h1>
        <x-village-nav :village="$village" route="market.show"><a class="name" href="{{ route('village.show', $village->id) }}" title="Zurück ins Dorf">{{ $village->name }}</a></x-village-nav>
        <div>
            <p data-live="head"><x-attacks :count="$attacks" :village="$attackedVillage" /> <x-population :used="$population" :capacity="$populationCapacity" :village="$village" /></p>
            <p>Händler: <strong>{{ $free }} von {{ $total }}</strong> frei</p>
        </div>
    </div>
    <x-resource-bar :resources="$resources" :capacity="$capacity" />

    @if ($errors->any() && ! $errors->has('game'))
        <p class="notice bad" role="alert">{{ $errors->first() }}</p>
    @endif

    @if ($total === 0)
        <p class="notice full">In diesem Dorf gibt es noch keinen Markt. <a href="{{ route('village.show', $village->id) }}">Baue ihn</a>, um zu handeln.</p>
    @endif

    <div class="columns">
        <div class="stack">
            <div class="live" data-live="transports">
            @if ($transports->isNotEmpty())
                <section class="card">
                    <h2>Unterwegs</h2>
                    @foreach ($transports as $transport)
                        @php($inbound = $transport->target_village_id === $village->id)
                        @php($other = $inbound ? $transport->origin : $transport->target)
                        @php($ms = $transport->arrives_at->getTimestampMs() - $now->getTimestampMs())
                        <div class="order">
                            <div>
                                <strong>{{ $inbound ? 'Lieferung von' : 'Lieferung an' }} <a href="{{ route('map.village', $other->id) }}">{{ $other->name }}</a> ({{ $other->x }}|{{ $other->y }})</strong>
                                <x-amounts :resources="$transport->goods()" />
                                <p>Ankunft in <span data-countdown="{{ $ms }}" data-done="gleich" data-reload>{{ Format::duration($ms) }}</span></p>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif
            </div>

            <section class="card" id="angebote">
                <h2>Angebote</h2>
                <nav class="tabs" aria-label="Angebote filtern">
                    <a href="{{ route('market.show', $village->id) }}#angebote" @if (! $wanted) aria-current="true" @endif>Alle</a>
                    @foreach (Resource::cases() as $resource)
                        <a href="{{ route('market.show', ['village' => $village->id, 'suche' => $resource->value]) }}#angebote" @if ($wanted === $resource) aria-current="true" @endif>{{ $resource->label() }}</a>
                    @endforeach
                </nav>
                @if ($offers->isEmpty())
                    <p>Gerade bietet niemand etwas an.</p>
                @else
                    <ul class="items">
                        @foreach ($offers as $offer)
                            <li>
                                <div>
                                    <div class="trade">Du bekommst <x-goods :resource="$offer->sell_resource" :amount="$offer->sell_amount" /> für <x-goods :resource="$offer->buy_resource" :amount="$offer->buy_amount" /></div>
                                    <small><x-player :user="$offer->village->user" /> · {{ Format::duration($travel($offer->village)) }} Laufzeit · {{ $offer->lots }} {{ $offer->lots === 1 ? 'Paket' : 'Pakete' }}</small>
                                </div>
                                @if ($total > 0)
                                    <form class="inline" method="post" action="{{ route('market.accept', [$village->id, $offer->id]) }}">
                                        @csrf
                                        <label class="sr-only" for="take-{{ $offer->id }}">Pakete</label>
                                        <input class="amount" id="take-{{ $offer->id }}" name="take" type="number" inputmode="numeric" min="1" max="{{ $offer->lots }}" value="1" required>
                                        <button class="button" type="submit">Tauschen</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <x-pager :pages="$offers" />
                @endif
            </section>
        </div>

        <div class="stack">
            @if ($total > 0)
                <section class="card" id="senden">
                    <h2>Rohstoffe senden</h2>
                    <form method="post" action="{{ route('market.send', $village->id) }}">
                        @csrf
                        @if ($ownVillages->isNotEmpty())
                            {{-- Füllt nur die Koordinaten aus, ohne JavaScript bleibt es deshalb verborgen. --}}
                            <div class="field" data-destinations hidden>
                                <label for="own-village">Eigenes Dorf</label>
                                <select id="own-village" autocomplete="off">
                                    <option value="">– auswählen oder unten eintragen –</option>
                                    @foreach ($ownVillages as $own)
                                        <option value="{{ $own->x }}|{{ $own->y }}">{{ $own->name }} ({{ $own->x }}|{{ $own->y }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="field-row">
                            <x-field name="x" label="Ziel X" type="number" inputmode="numeric" min="0" :value="$target?->x" required />
                            <x-field name="y" label="Ziel Y" type="number" inputmode="numeric" min="0" :value="$target?->y" required />
                        </div>
                        <div class="field-row">
                            @foreach (Resource::cases() as $resource)
                                <div class="field">
                                    <label for="goods-{{ $resource->value }}">{{ $resource->label() }}</label>
                                    <input id="goods-{{ $resource->value }}" name="goods[{{ $resource->value }}]" type="number" inputmode="numeric" min="0" value="{{ old('goods.'.$resource->value) }}">
                                </div>
                            @endforeach
                        </div>
                        <button class="button" type="submit">Senden</button>
                        <p class="hint">Ein Händler trägt {{ Format::number(config('game.market.capacity')) }}. Was beim Empfänger nicht ins Lager passt, geht verloren.</p>
                    </form>
                </section>

                <section class="card">
                    <h2>Eigenes Angebot</h2>
                    <form method="post" action="{{ route('market.offer', $village->id) }}">
                        @csrf
                        @foreach (['sell' => 'Ich biete', 'buy' => 'Ich suche'] as $side => $label)
                            <div class="field-row">
                                <div class="field">
                                    <label for="{{ $side }}">{{ $label }}</label>
                                    <select id="{{ $side }}" name="{{ $side }}">
                                        @foreach (Resource::cases() as $resource)
                                            <option value="{{ $resource->value }}" @selected(old($side, $side === 'sell' ? 'wood' : 'clay') === $resource->value)>{{ $resource->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-field :name="$side.'_amount'" label="Menge" type="number" inputmode="numeric" min="1" required />
                            </div>
                        @endforeach
                        <x-field name="lots" label="Anzahl Pakete" type="number" inputmode="numeric" min="1" :max="config('game.market.max_lots')" value="1" required />
                        <button class="button" type="submit">Anbieten</button>
                        <p class="hint">Rohstoffe und Händler sind gebunden, solange das Angebot steht. Höchstens 1:{{ config('game.market.max_ratio') }}.</p>
                    </form>
                </section>

                @if ($ownOffers->isNotEmpty())
                    <section class="card">
                        <h2>Deine Angebote</h2>
                        <ul class="items">
                            @foreach ($ownOffers as $offer)
                                <li>
                                    <div>
                                        <div class="trade"><x-goods :resource="$offer->sell_resource" :amount="$offer->sell_amount" /> für <x-goods :resource="$offer->buy_resource" :amount="$offer->buy_amount" /></div>
                                        <small>{{ $offer->lots }} {{ $offer->lots === 1 ? 'Paket' : 'Pakete' }} übrig</small>
                                    </div>
                                    <form method="post" action="{{ route('market.withdraw', [$village->id, $offer->id]) }}">
                                        @csrf
                                        <button class="button secondary" type="submit">Zurücknehmen</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-layout>
