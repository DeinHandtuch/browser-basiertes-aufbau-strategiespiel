@use(App\Enums\Building)
@use(App\Support\Format)
<x-layout>
    <section class="hero">
        <div class="hero-text">
            @auth
                <h1>Willkommen, {{ auth()->user()->name }}!</h1>
                <p>{{ $joined->isEmpty() ? 'Such dir eine Welt aus und gründe dein erstes Dorf.' : 'In welcher Welt willst du weiterspielen?' }}</p>
            @else
                <h1>Aus einem Dorf wird ein Reich.</h1>
                <p>Baue dein Dorf aus, stelle Truppen auf und verbünde dich mit anderen. Die Welt läuft weiter, auch wenn du schläfst.</p>
                <div class="actions">
                    <a class="button" href="{{ route('register') }}">Dorf gründen</a>
                    <a class="button light" href="{{ route('login') }}">Anmelden</a>
                </div>
            @endauth
        </div>
        @include('home-art')
    </section>

    @if (auth()->check() && ! auth()->user()->hasVerifiedEmail())
        <p class="notice full">Bestätige zuerst deine E-Mail-Adresse, dann kannst du losspielen. <a href="{{ route('verification.notice') }}">Zur Bestätigung</a></p>
    @endif

    <h2 class="section-title">{{ auth()->check() ? 'Wähle deine Welt' : 'Diese Welten warten auf dich' }}</h2>
    @if ($worlds->isEmpty())
        <p>Gerade ist keine Welt offen. Schau später noch einmal vorbei.</p>
    @endif
    <ul class="worlds">
        @foreach ($worlds as $world)
            @php($isMine = $joined->contains($world->id))
            @php($full = ! $isMine && $world->isFull($world->players_count))
            <li @class(['card', 'world', 'mine' => $isMine])>
                <div class="world-head">
                    <h3>{{ $world->name }}</h3>
                    <span class="speed">{{ Format::factor($world->speed) }}x <span class="sr-only">Geschwindigkeit</span></span>
                </div>
                <dl class="facts">
                    <div><dt>Spieler</dt><dd>{{ Format::number($world->players_count) }}{{ $world->max_players === null ? '' : ' von '.Format::number($world->max_players) }}</dd></div>
                    @if ($isMine)
                        <div><dt>Deine Dörfer</dt><dd>{{ $mine[$world->id]->villages ?? 0 }}</dd></div>
                        <div><dt>Deine Punkte</dt><dd>{{ Format::number($mine[$world->id]->points ?? 0) }}</dd></div>
                    @else
                        <div><dt>Gestartet</dt><dd>{{ $world->created_at->timezone(config('game.world.display_timezone'))->format('d.m.Y') }}</dd></div>
                    @endif
                    <div><dt>Siegziel</dt><dd>{{ $world->isFinished() ? 'entschieden' : $world->goal->label() }}</dd></div>
                </dl>
                @if (auth()->user()?->hasVerifiedEmail())
                    <div class="actions">
                        @if ($full)<button class="button" type="button" disabled aria-label="{{ $world->name }} ist voll">Voll</button>@else
                        <form method="post" action="{{ route('worlds.enter', $world->id) }}">
                            @csrf
                            <button class="button" type="submit" aria-label="{{ $world->name }}: {{ $world->isFinished() ? 'ansehen' : ($isMine ? 'spielen' : 'beitreten') }}">{{ $world->isFinished() ? 'Ansehen' : ($isMine ? 'Spielen' : 'Beitreten') }}</button>
                        </form>
                        @endif
                        <a class="button secondary" href="{{ route('worlds.show', $world->id) }}" aria-label="Infos zu {{ $world->name }}">Infos</a>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($victories->isNotEmpty())
        <h2 class="section-title hall-title"><img src="/img/trophy.svg" alt="" width="40" height="40">Ruhmeshalle</h2>
        <section class="card hall">
            <ul class="items">
                @foreach ($victories as $victory)
                    <li><div><strong>{{ $victory->winnerName() }}</strong> hat {{ $victory->world_name }} gewonnen<small>{{ $victory->goal->label() }} · {{ Format::number($victory->villages) }} {{ $victory->villages === 1 ? 'Dorf' : 'Dörfer' }} · {{ Format::number($victory->points) }} Punkte · {{ $victory->won_at->timezone(config('game.world.display_timezone'))->format('d.m.Y') }}</small></div></li>
                @endforeach
            </ul>
        </section>
    @endif

    @guest
        <h2 class="section-title">So wird aus deinem Dorf ein Reich</h2>
        <ul class="worlds">
            @foreach ([
                [Building::Woodcutter, 'Wirtschaften', 'Gewinne Holz, Lehm und Eisen und baue 13 verschiedene Gebäude aus.'],
                [Building::Barracks, 'Kämpfen', 'Bilde Truppen aus, plündere Barbarendörfer und erobere neue Dörfer.'],
                [Building::Market, 'Verbünden', 'Gründe einen Stamm, handle mit Nachbarn und stimme dich im Forum ab.'],
            ] as [$building, $title, $text])
                <li class="card">
                    <svg class="portrait" viewBox="-80 -90 160 120" aria-hidden="true">@include('village.art', ['stage' => 3])</svg>
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    @endguest
</x-layout>
