<li>
    <div>
        <strong>{{ ['ban' => 'Gesperrt', 'unban' => 'Entsperrt', 'rename' => 'Umbenannt', 'profile' => 'Profil geleert', 'remove' => 'Text gelöscht', 'role' => 'Rolle geändert', 'report' => 'Meldung', 'flag' => 'Mehrfachkonto', 'retry' => 'Wiederholt', 'world' => 'Welt', 'announce' => 'Rundmeldung', 'test' => 'Testdorf'][$action->action] ?? $action->action }}</strong>
        @if ($action->target) <a href="{{ route('admin.player', $action->target_id) }}">{{ $action->target->name }}</a> @endif
        @if ($action->details) <p>{{ $action->details }}</p> @endif
        <small>{{ $action->user->name ?? 'Befehlszeile oder gelöschtes Konto' }}, <x-when :time="$action->created_at" /></small>
    </div>
</li>
