<li>
    <div>
        <strong>{{ $report->type->label() }}</strong> von @if ($report->reported) <a href="{{ route('admin.player', $report->reported_id) }}">{{ $report->reported->name }}</a> @else gelöschtem Konto @endif
        <small>Gemeldet von {{ $report->reporter->name ?? 'gelöschtem Konto' }}, <x-when :time="$report->created_at" /></small>
        <p>Grund: {{ $report->reason }}</p>
        @if ($report->content !== null) <div class="quote">{{ $report->content }}</div> @endif
    </div>
    @if ($report->handled_at)
        <small>Erledigt</small>
    @else
        <form method="post" action="{{ route('admin.reports.handle', $report->id) }}">@csrf<button class="button secondary" type="submit">Erledigt</button></form>
    @endif
</li>
