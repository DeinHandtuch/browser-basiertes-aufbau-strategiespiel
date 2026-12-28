<x-layout title="Mehrfachkonten">
    @include('admin.nav')
    <p class="notice full">Das sind Hinweise, keine Beweise: Auch Familien und Wohngemeinschaften teilen sich Anschluss und Geräte. Frag im Zweifel nach, bevor du sperrst.</p>
    <p><a href="{{ route('admin.flags', $done ? [] : ['erledigt' => 1]) }}">{{ $done ? 'Offene' : 'Entschiedene' }} anzeigen</a></p>
    <section class="card">
        @if ($flags->isEmpty())
            <p>{{ $done ? 'Noch nichts entschieden.' : 'Keine offenen Hinweise.' }}</p>
        @else
            <ul class="items">@foreach ($flags as $flag) @include('admin.flag-item') @endforeach</ul>
            <x-pager :pages="$flags" />
        @endif
    </section>
</x-layout>
