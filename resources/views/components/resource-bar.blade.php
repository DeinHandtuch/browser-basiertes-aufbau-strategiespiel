@props(['resources', 'capacity'])
@use(App\Support\Format)
{{-- Die Zahlen laufen per JavaScript weiter. Verbindlich ist immer der Server. --}}
<section class="resources" data-live="resources" aria-label="Rohstoffe">
    @foreach ($resources as $resource)
        <div class="resource" tabindex="0" aria-describedby="tip-{{ $resource['key'] }}" data-resource data-milli="{{ $resource['milli'] }}" data-per-hour="{{ $resource['perHour'] }}" data-capacity="{{ $capacity }}">
            <img src="/img/{{ $resource['key'] }}.svg" alt="" width="28" height="28">
            <div>
                <span class="resource-name">{{ $resource['label'] }}</span>
                <strong data-amount>{{ Format::number($resource['milli'] / 1000) }}</strong>
            </div>
            <progress max="{{ $capacity }}" value="{{ intdiv($resource['milli'], 1000) }}" aria-label="{{ $resource['label'] }}: Füllstand des Lagers"></progress>
            <div class="tip" id="tip-{{ $resource['key'] }}" role="tooltip">
                <strong>+{{ Format::number($resource['perHour']) }} pro Stunde</strong>
                @if ($resource['msUntilFull'] !== null)
                    <span data-countdown="{{ $resource['msUntilFull'] }}" data-prefix="Lager voll in " data-done="Lager ist voll">{{ $resource['msUntilFull'] > 0 ? 'Lager voll in '.Format::duration($resource['msUntilFull']) : 'Lager ist voll' }}</span>
                @endif
            </div>
        </div>
    @endforeach
</section>
