@props(['time'])
<time datetime="{{ $time->toIso8601String() }}">{{ $time->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i') }} Uhr</time>
