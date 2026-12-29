@props(['count', 'village'])
@use(App\Support\Format)
{{-- Schwert mit der Zahl eingehender Angriffe, führt zu den Truppenbewegungen des Dorfs mit der ID $village --}}
@if ($count > 0)
<a class="has-tip attacks" href="{{ route('village.show', $village) }}#truppenbewegungen"><img src="/img/sword.svg" alt="Eingehende Angriffe:" width="22" height="22">{{ Format::number($count) }}<span class="tip" aria-hidden="true">{{ $count === 1 ? 'Eingehender Angriff' : 'Eingehende Angriffe' }}</span></a>
@endif
