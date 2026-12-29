{{-- Stufe und Platz des Lagers. Braucht $village und $capacity. --}}
@use(App\Enums\Building)
@use(App\Support\Format)
<a class="store" href="{{ route('village.building', [$village->id, Building::Storage]) }}">
    <img src="/img/resources.svg" alt="" width="36" height="36">
    <span>Lager, Stufe {{ $village->level(Building::Storage) }}</span>
    <small>Platz für je <strong>{{ Format::number($capacity) }}</strong></small>
</a>
