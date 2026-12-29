@props(['count', 'village'])
@use(App\Support\Format)
{{-- Schwert mit der Zahl der Angriffe auf dieses Dorf, führt zu den Truppenbewegungen --}}
@if ($count > 0)
<a class="has-tip attacks" href="{{ route('village.show', $village->id) }}#truppenbewegungen"><img src="/img/sword.svg" alt="Eingehende Angriffe:" width="22" height="22">{{ Format::number($count) }}<span class="tip" aria-hidden="true">{{ $count === 1 ? 'Eingehender Angriff' : 'Eingehende Angriffe' }}</span></a>
@endif
