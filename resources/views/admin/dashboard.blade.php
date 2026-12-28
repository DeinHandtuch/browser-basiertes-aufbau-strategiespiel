@use(App\Enums\UserRole)
@use(App\Support\Format)
<x-layout title="Verwaltung">
    @include('admin.nav')
    <div class="stack">
        @if ($waitingSince)
            <p class="notice bad" role="alert">Fällige Ereignisse warten seit {{ $waitingSince->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i:s') }} Uhr. Läuft der Worker?</p>
        @endif
        <section class="card">
            <h2>Zu tun</h2>
            <dl class="facts">
                <div><dt><a href="{{ route('admin.reports') }}">Offene Meldungen</a></dt><dd>{{ Format::number($openReports) }}</dd></div>
                <div><dt><a href="{{ route('admin.flags') }}">Hinweise auf Mehrfachkonten</a></dt><dd>{{ Format::number($openFlags) }}</dd></div>
            </dl>
        </section>
        <section class="card">
            <h2>Alle Welten zusammen</h2>
            <dl class="facts">
                @foreach ($stats as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ Format::number($value) }}</dd></div>
                @endforeach
            </dl>
        </section>
        @if ($failed->isNotEmpty())
            <section class="card">
                <h2>Gescheiterte Ereignisse</h2>
                <p class="hint">Behebe erst die Ursache, dann wiederhole das Ereignis.</p>
                <ul class="items">
                    @foreach ($failed as $event)
                        <li>
                            <div>{{ $event->type->value }} {{ $event->id }}<small>{{ Str::limit($event->error, 200) }}</small></div>
                            @if (auth()->user()->role === UserRole::Admin)
                                <form method="post" action="{{ route('admin.retry', $event->id) }}">@csrf<button class="button secondary" type="submit">Wiederholen</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layout>
