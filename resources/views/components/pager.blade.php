@props(['pages', 'back' => 'Zurück', 'next' => 'Weiter'])
@if ($pages->hasPages())
    <nav class="pager" aria-label="Seiten">
        @if ($pages->previousPageUrl()) <a class="button secondary" href="{{ $pages->previousPageUrl() }}">{{ $back }}</a> @endif
        @if ($pages->nextPageUrl()) <a class="button secondary" href="{{ $pages->nextPageUrl() }}">{{ $next }}</a> @endif
    </nav>
@endif
