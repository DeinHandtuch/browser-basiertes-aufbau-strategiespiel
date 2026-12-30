@php($deletable = auth()->user()->role === App\Enums\UserRole::Admin)
<x-layout title="Meldungen" script="select">
    @include('admin.nav')
    <p><a href="{{ route('admin.reports', $done ? [] : ['erledigt' => 1]) }}">{{ $done ? 'Offene' : 'Erledigte' }} anzeigen</a></p>
    <section class="card">
        @if ($reports->isEmpty())
            <p>{{ $done ? 'Noch nichts erledigt.' : 'Keine offenen Meldungen.' }}</p>
        @elseif ($deletable)
            <x-selection :action="route('admin.reports.destroy')" :newest="$newest" :fields="$done ? ['erledigt' => 1] : []" :more="$reports->hasPages()" :hint="'Löscht alle '.($done ? 'erledigten' : 'offenen').' Meldungen, auch die auf den anderen Seiten.'">
                <ul class="items">@foreach ($reports as $report) @include('admin.report-item', ['pick' => true]) @endforeach</ul>
                <x-pager :pages="$reports" />
            </x-selection>
            <p class="hint">Hier verschwindet nur die Meldung. Den gemeldeten Text löschst du mit dem Knopf am Eintrag.</p>
        @else
            <ul class="items">@foreach ($reports as $report) @include('admin.report-item') @endforeach</ul>
            <x-pager :pages="$reports" />
        @endif
    </section>
</x-layout>
