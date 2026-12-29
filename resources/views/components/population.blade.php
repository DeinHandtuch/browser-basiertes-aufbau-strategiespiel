@props(['used', 'capacity' => null, 'village' => null])
@use(App\Enums\Building)
@use(App\Support\Format)
{{-- Bauer und Zahlen, mit $village ein Link zum Bauernhof. Das Wort erscheint beim Darüberfahren. --}}
@if ($village)
<a class="has-tip population" href="{{ route('village.building', [$village->id, Building::Farm]) }}">
@else
<span class="has-tip" tabindex="0">
@endif
<img class="farmer" src="/img/farmer.svg" alt="Bevölkerung" width="22" height="22">{{ Format::number($used) }}@if ($capacity !== null) / {{ Format::number($capacity) }}@endif<span class="tip" aria-hidden="true">Bevölkerung</span>
@if ($village)
</a>
@else
</span>
@endif
