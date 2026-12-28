@props(['user'])
@if ($user) <a href="{{ route('player', $user->id) }}">{{ $user->name }}</a> @else <span>Ehemaliger Spieler</span> @endif
