<x-layout title="Meldungen">
    @include('admin.nav')
    <p><a href="{{ route('admin.reports', $done ? [] : ['erledigt' => 1]) }}">{{ $done ? 'Offene' : 'Erledigte' }} anzeigen</a></p>
    <section class="card">
        @if ($reports->isEmpty())
            <p>{{ $done ? 'Noch nichts erledigt.' : 'Keine offenen Meldungen.' }}</p>
        @else
            <ul class="items">@foreach ($reports as $report) @include('admin.report-item') @endforeach</ul>
            <x-pager :pages="$reports" />
        @endif
    </section>
</x-layout>
