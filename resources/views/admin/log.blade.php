<x-layout title="Protokoll">
    @include('admin.nav')
    <section class="card">
        @if ($actions->isEmpty())
            <p>Noch keine Einträge.</p>
        @else
            <ul class="items">@foreach ($actions as $action) @include('admin.action-item') @endforeach</ul>
            <x-pager :pages="$actions" back="Neuere" next="Ältere" />
        @endif
    </section>
</x-layout>
