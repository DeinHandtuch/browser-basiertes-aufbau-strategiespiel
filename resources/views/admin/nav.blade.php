<h1>Verwaltung</h1>
<nav class="tabs" aria-label="Verwaltung">
    @foreach (['admin' => 'Übersicht', 'admin.players' => 'Spieler', 'admin.reports' => 'Meldungen', 'admin.flags' => 'Mehrfachkonten', 'admin.log' => 'Protokoll', ...(auth()->user()->role === App\Enums\UserRole::Admin ? ['admin.access' => 'Zugriffe', 'admin.worlds' => 'Welten', 'admin.announcements' => 'Rundmeldungen'] : [])] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if ($errors->any() && ! $errors->has('game'))
    <p class="notice bad" role="alert">{{ $errors->first() }}</p>
@endif
