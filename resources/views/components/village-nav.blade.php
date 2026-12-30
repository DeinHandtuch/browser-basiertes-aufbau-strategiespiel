@props(['village', 'route' => null, 'extra' => [], 'url' => null, 'except' => null])
{{-- Dorfname mit Pfeilen zum vorigen und nächsten Dorf. Die Pfeile bleiben auf derselben Art Seite.
     Wohin sie führen, sagt $route oder die Funktion $url. Das Dorf mit der ID $except wird übersprungen. --}}
@php
    $villages = auth()->user()->villages()->byName()->get(['id', 'name']);
    $total = $villages->count();
    $villages = $villages->reject(fn ($other): bool => $other->id === $except)->values();
    $count = $villages->count();
    $url ??= fn ($other) => route($route, [$other->id, ...$extra]);
    $at = (int) $villages->search(fn ($other): bool => $other->is($village));
    $previous = $villages[($at + $count - 1) % $count];
    $next = $villages[($at + 1) % $count];
@endphp
<div class="village-nav">
    @if ($count > 1)
        <a class="arrow" rel="prev" href="{{ $url($previous) }}" title="{{ $previous->name }}" aria-label="Voriges Dorf: {{ $previous->name }}"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
    @endif
    {{ $slot }}
    @if ($count > 1)
        <a class="arrow" rel="next" href="{{ $url($next) }}" title="{{ $next->name }}" aria-label="Nächstes Dorf: {{ $next->name }}"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
    @endif
    <a class="all-villages" href="{{ route('villages') }}">Alle Dörfer ({{ $total }})</a>
</div>
