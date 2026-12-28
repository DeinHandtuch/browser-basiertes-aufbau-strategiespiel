<x-layout :title="$title">
    <section class="card report">
        <h1>{{ $title }}</h1>
        @if ($text === '')
            <p>Der Betreiber hat diesen Text noch nicht hinterlegt.</p>
        @else
            <div class="text">{{ $text }}</div>
        @endif
    </section>
</x-layout>
