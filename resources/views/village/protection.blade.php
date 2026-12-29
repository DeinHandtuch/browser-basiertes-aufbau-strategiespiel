{{-- Anfängerschutz: ausblendbar, dann bleibt ein kleiner Knopf zum Anzeigen. --}}
@php($hidden = $user->hidesProtection())
<form @class(['protection', 'notice full' => ! $hidden]) method="post" action="{{ route('settings.protection') }}">
    @csrf
    <input type="hidden" name="hide" value="{{ $hidden ? 0 : 1 }}">
    @if ($hidden)
        <button class="protection-chip" type="submit"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 2l8 3v6c0 5-3.400 9-8 11-4.600-2-8-6-8-11V5z" fill="currentColor"/></svg>Anfängerschutz anzeigen</button>
    @else
        <p>Dein Anfängerschutz gilt bis <strong>{{ $protectedUntil->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i') }} Uhr</strong>.</p>
        <button class="linkbutton" type="submit" aria-label="Anfängerschutz ausblenden">Ausblenden</button>
    @endif
</form>
