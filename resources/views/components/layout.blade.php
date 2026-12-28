@props(['title' => null, 'bare' => false, 'script' => false])
{{-- Ohne eigene Wahl entscheidet die Einstellung des Geräts. --}}
{{-- Spielmenü und Weltname gibt es nur auf den Seiten einer Welt. --}}
@php($playing = ! $bare && request()->attributes->get('inWorld') && request()->is('spiel', 'spiel/*'))
@php($theme = in_array(request()->cookie('theme'), ['light', 'dark'], true) ? request()->cookie('theme') : null)
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $theme === 'dark' ? '#14201b' : '#22382f' }}">
    <title>{{ $title ? $title.' – ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" href="/img/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/css/game.css?v={{ filemtime(public_path('css/game.css')) }}">
    @if ($theme !== 'light')
        <link rel="stylesheet" href="/css/dark.css?v={{ filemtime(public_path('css/dark.css')) }}" @if ($theme === null) media="(prefers-color-scheme: dark)" @endif>
    @endif
    @if ($script)
        <script src="/js/{{ $script === true ? 'game' : $script }}.js?v={{ filemtime(public_path('js/'.($script === true ? 'game' : $script).'.js')) }}" defer></script>
    @endif
    @if ($playing)
        @php($player = auth()->user())
        @php($mine = $player->villages()->orderBy('name')->orderBy('id')->get(['id', 'points']))
        @php($hotkeys = $player->hotkeys())
        <script src="/js/hotkeys.js?v={{ filemtime(public_path('js/hotkeys.js')) }}" defer></script>
    @endif
</head>
<body @if ($playing) data-hotkeys="{{ json_encode(App\Support\HotkeyTargets::for($hotkeys, $mine->modelKeys(), app(App\Game\CurrentVillage::class)->rememberedId(request()))) }}" @endif>
    <header class="topbar">
        <a class="brand" href="{{ route('home') }}">
            <img src="/img/logo.svg" alt="" width="32" height="32">
            <span>{{ config('app.name') }}</span>
        </a>
        {{-- Fehlerseiten kommen ohne Datenbankzugriff aus. --}}
        @unless ($bare)
            {{-- Beide Knöpfe sind da, das Stylesheet zeigt den passenden. --}}
            <div class="tools">
            @auth
                <a class="linklike" href="{{ route('settings') }}" title="Einstellungen"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 8.500a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M10.300 2.500h3.400l.5 2.600 1.900.8 2.200-1.500 2.400 2.400-1.500 2.200.8 1.900 2.600.5v3.400l-2.600.5-.8 1.900 1.500 2.200-2.400 2.400-2.200-1.500-1.900.8-.5 2.600h-3.400l-.5-2.600-1.900-.8-2.200 1.500-2.400-2.400 1.500-2.200-.8-1.900-2.600-.5v-3.400l2.600-.5.8-1.900-1.500-2.200 2.400-2.400 2.200 1.500 1.900-.8z" transform="translate(1.200 1.200) scale(.9)" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round"/></svg><span>Einstellungen</span></a>
            @endauth
            <form class="theme" method="post" action="{{ route('theme') }}">
                @csrf
                <button class="linklike to-dark" name="theme" value="dark" type="submit" aria-label="Dunkler Modus" title="Dunkler Modus"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.500 4a8.500 8.500 0 1 0 10.500 10.500z" fill="currentColor"/></svg></button>
                <button class="linklike to-light" name="theme" value="light" type="submit" aria-label="Heller Modus" title="Heller Modus"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="4.500" fill="currentColor"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
            </form>
            </div>
            <nav class="topnav" aria-label="Konto">
                @auth
                    @if (auth()->user()->role->rank() > 0)
                        <a href="{{ route('admin') }}">Verwaltung</a>
                    @endif
                    @if ($playing)
                        <a class="world-link" href="{{ route('home') }}" aria-label="Welt wechseln, gerade {{ app(App\Game\Worlds::class)->current()->name }}">{{ app(App\Game\Worlds::class)->current()->name }}</a>
                    @elseif (request()->attributes->get('inWorld') && ! request()->routeIs('home'))
                        <a href="{{ route('game') }}">Spielen</a>
                    @endif
                    <a href="{{ route('account') }}">Konto</a>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="linklike" type="submit">Abmelden</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Anmelden</a>
                    <a href="{{ route('register') }}">Registrieren</a>
                @endauth
            </nav>
        @endunless
    </header>
    @if ($playing)
        <nav class="gamenav" aria-label="Spiel">
            @foreach ([
                ['game', 'Dorf', ['game', 'village.*', 'villages', 'market', 'market.*'], 0],
                ['troops', 'Truppen', ['troops', 'troops.*', 'movements.*'], 0],
                ['simulator', 'Simulator', ['simulator'], 0],
                ['map', 'Karte', ['map', 'map.*'], 0],
                ['reports.index', 'Berichte', ['reports.*'], $player->unreadReports()],
                ['messages', 'Post', ['messages', 'messages.*'], $player->unreadMessages()],
                ['tribe', 'Stamm', ['tribe', 'tribe.*', 'forum', 'forum.*'], $player->tribeNews()],
                ['ranking', 'Rangliste', ['ranking', 'ranking.*', 'player', 'profile'], 0],
            ] as [$route, $label, $patterns, $news])
                <a href="{{ route($route) }}" @if ($key = $hotkeys[['game' => 'village'][$route] ?? $route] ?? '') title="Taste {{ mb_strtoupper($key) }}" @endif @if (request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}@if ($news) <span class="badge">{{ $news }}<span class="sr-only"> neu</span></span>@endif @if ($route === 'ranking')<small>{{ App\Support\Format::number((int) $mine->sum('points')) }}<span class="sr-only"> Punkte</span></small>@endif</a>
            @endforeach
        </nav>
    @endif
    <main class="page">
        @if (! $bare && session('status'))
            <p class="notice" role="status">{{ session('status') }}</p>
        @endif
        @if (! $bare && ($news = auth()->user()?->nextAnnouncement()))
            <section class="announcement" aria-label="Rundmeldung">
                <h2>{{ $news->subject }}</h2>
                <p class="text">{{ $news->body }}</p>
                <form method="post" action="{{ route('announcements.read', $news->id) }}">
                    @csrf
                    <small>Rundmeldung der Spielleitung, <x-when :time="$news->created_at" /></small>
                    <button class="button secondary" type="submit">Verstanden</button>
                </form>
            </section>
        @endif
        @if (! $bare)
            @error('game')
                <p class="notice bad" role="alert">{{ $message }}</p>
            @enderror
        @endif
        @if ($playing)<x-goal-news :world="app(App\Game\Worlds::class)->current()" />@endif
        {{ $slot }}
    </main>
    <footer class="footer">@if ($playing)<a href="{{ route('worlds.show', app(App\Game\Worlds::class)->id()) }}">Weltinfos</a> @endif @if (! $bare && auth()->check())<a href="{{ route('announcements') }}">Rundmeldungen</a> @endif<a href="{{ route('imprint') }}">Impressum</a> <a href="{{ route('privacy') }}">Datenschutz</a></footer>
</body>
</html>
