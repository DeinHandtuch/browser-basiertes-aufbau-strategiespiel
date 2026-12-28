@props(['resources', 'capacity'])
@use(App\Support\Format)
{{-- Die Zahlen laufen per JavaScript weiter. Verbindlich ist immer der Server. --}}
<section class="resources" aria-label="Rohstoffe">
    @foreach ($resources as $resource)
        <div class="resource" data-resource data-milli="{{ $resource['milli'] }}" data-per-hour="{{ $resource['perHour'] }}" data-capacity="{{ $capacity }}">
            <img src="/img/{{ $resource['key'] }}.svg" alt="" width="28" height="28">
            <div>
                <span class="resource-name">{{ $resource['label'] }}</span>
                <strong data-amount>{{ Format::number($resource['milli'] / 1000) }}</strong>
            </div>
            <progress max="{{ $capacity }}" value="{{ intdiv($resource['milli'], 1000) }}" aria-label="{{ $resource['label'] }}: Füllstand des Lagers"></progress>
        </div>
    @endforeach
</section>
