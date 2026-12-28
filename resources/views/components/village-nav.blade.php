@props(['village', 'route', 'extra' => []])
{{-- Dorfname mit Pfeilen zum vorigen und nächsten Dorf. Die Pfeile bleiben auf derselben Art Seite. --}}
@php
    $villages = auth()->user()->villages()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    $count = $villages->count();
    $at = (int) $villages->search(fn ($other): bool => $other->is($village));
    $previous = $villages[($at + $count - 1) % $count];
    $next = $villages[($at + 1) % $count];
@endphp
<div class="village-nav">
    @if ($count > 1)
        <a class="arrow" rel="prev" href="{{ route($route, [$previous->id, ...$extra]) }}" title="{{ $previous->name }}" aria-label="Voriges Dorf: {{ $previous->name }}"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
    @endif
    {{ $slot }}
    @if ($count > 1)
        <a class="arrow" rel="next" href="{{ route($route, [$next->id, ...$extra]) }}" title="{{ $next->name }}" aria-label="Nächstes Dorf: {{ $next->name }}"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
    @endif
    <a class="all-villages" href="{{ route('villages') }}">Alle Dörfer ({{ $count }})</a>
</div>
