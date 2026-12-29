@props(['used', 'capacity' => null])
@use(App\Support\Format)
{{-- Bauer und Zahlen. Das Wort erscheint beim Darüberfahren oder Antippen. --}}
<span class="has-tip" tabindex="0"><img class="farmer" src="/img/farmer.svg" alt="Bevölkerung" width="22" height="22">{{ Format::number($used) }}@if ($capacity !== null) / {{ Format::number($capacity) }}@endif<span class="tip" aria-hidden="true">Bevölkerung</span></span>
