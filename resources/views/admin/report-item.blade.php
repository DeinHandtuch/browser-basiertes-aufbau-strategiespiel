@use(App\Enums\ReportSubject)
@php
    $byRank = $report->reported === null || auth()->user()->role->rank() > $report->reported->role->rank();
    $item = $report->item();
@endphp
<li>
    @if ($pick ?? false) <x-pick :id="$report->id" :label="'Meldung '.$report->id" /> @endif
    <div>
        <strong>{{ $report->type->label() }}</strong> von @if ($report->reported) <a href="{{ route('admin.player', $report->reported_id) }}">{{ $report->reported->name }}</a> @else gelöschtem Konto @endif
        <small>Gemeldet von {{ $report->reporter->name ?? 'gelöschtem Konto' }}, <x-when :time="$report->created_at" /></small>
        <p>Grund: {{ $report->reason }}</p>
        @if ($report->content !== null) <div class="quote">{{ $report->content }}</div> @endif
        @if ($report->type !== ReportSubject::Player && $item === null) <small>Dieser Text ist für alle gelöscht. Die Kopie hier sieht nur die Spielleitung.</small> @endif
    </div>
    <div class="inline">
        @if ($item !== null && $byRank)
            <form method="post" action="{{ route('admin.reports.remove', $report->id) }}">@csrf<button class="button danger" type="submit">{{ $report->type->label() }} löschen</button></form>
        @elseif ($report->type === ReportSubject::Player && $report->reported && $byRank)
            <a class="button secondary" href="{{ route('admin.player', $report->reported_id) }}#profile">Profil prüfen</a>
        @endif
        @if ($report->handled_at)
            <small>Erledigt</small>
        @else
            <form method="post" action="{{ route('admin.reports.handle', $report->id) }}">@csrf<button class="button secondary" type="submit">Erledigt</button></form>
        @endif
    </div>
</li>
