<h1>Rangliste</h1>
<nav class="tabs" aria-label="Rangliste wählen">
    <a href="{{ route('ranking') }}" @if ($tab === 'players') aria-current="page" @endif>Spieler</a>
    <a href="{{ route('ranking.tribes') }}" @if ($tab === 'tribes') aria-current="page" @endif>Stämme</a>
    <a href="{{ route('player', auth()->id()) }}">Mein Profil</a>
</nav>
<form class="inline" method="get" action="{{ url()->current() }}">
    <div class="field"><label for="name">Name beginnt mit</label><input id="name" name="name" value="{{ $search }}" maxlength="50"></div>
    <button class="button secondary" type="submit">Suchen</button>
</form>
@if ($own)
    <p class="spaced">{{ $tab === 'players' ? 'Du bist' : 'Dein Stamm ist' }} auf <a href="{{ url()->current() }}">Platz {{ $own->place }}</a>. <a href="{{ url()->current() }}?page=1">Zur Spitze</a></p>
@endif
