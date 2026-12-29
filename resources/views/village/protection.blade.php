{{-- Hinweis auf den Anfängerschutz. Ausgeblendet kommt er nur über die Einstellungen zurück. --}}
<form class="protection notice full" method="post" action="{{ route('settings.protection') }}">
    @csrf
    <p>Dein Anfängerschutz gilt bis <strong>{{ $protectedUntil->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i') }} Uhr</strong>.</p>
    <button class="linkbutton" type="submit" aria-label="Anfängerschutz ausblenden" title="In den Einstellungen kannst du ihn wieder einschalten.">Ausblenden</button>
</form>
