@use(App\Enums\Hotkey)
<x-layout title="Einstellungen" script="settings">
    <h1>Einstellungen</h1>
    <form class="stack" method="post" autocomplete="off" action="{{ route('settings.update') }}">
        @csrf
        <section class="card">
            <h2>Anzeige</h2>
            {{-- Ohne eigene Wahl gilt das Gerät. Den Stand kennt nur der Browser, settings.js trägt ihn ein. --}}
            @php($theme = old('theme') ?? request()->cookie('theme'))
            <label class="switch">
                <input type="checkbox" role="switch" data-dark @checked($theme === 'dark') @if (! in_array($theme, ['light', 'dark'], true)) data-system @endif>
                <span>Dunkler Modus</span>
            </label>
            <input type="hidden" name="theme" value="{{ old('theme') }}" @disabled(! old('theme'))>
            <p class="hint">Gilt für diesen Browser. Solange du nichts wählst, richtet sich das Spiel nach deinem Gerät.</p>
            <label class="switch">
                <input type="checkbox" role="switch" name="day_night" value="1" @checked($errors->any() ? old('day_night') : $user->wantsDayAndNight())>
                <span>Tag und Nacht im Dorf</span>
            </label>
            <p class="hint">Das Dorf wird nach Sonnenuntergang dunkel. Ausgeschaltet bleibt es immer Tag.</p>
            <label class="switch">
                <input type="checkbox" role="switch" name="show_protection" value="1" @checked($errors->any() ? old('show_protection') : ! $user->hidesProtection())>
                <span>Anfängerschutz im Dorf anzeigen</span>
            </label>
            <p class="hint">Zeigt im Dorf, wie lange du noch geschützt bist. Der Schutz selbst gilt auch ausgeschaltet.</p>
        </section>
        <section class="card">
            <h2>Tasten</h2>
            <p>Klicke in ein Feld und drücke die gewünschte Taste. Möglich sind Buchstaben, Ziffern und Pfeiltasten. Ein leeres Feld schaltet die Taste ab.</p>
            @error('hotkeys')<p class="error">{{ $message }}</p>@enderror
            <div class="hotkeys">
                @foreach (Hotkey::cases() as $hotkey)
                    @php($old = old("hotkeys.{$hotkey->value}"))
                    <div>
                        <label for="hotkey-{{ $hotkey->value }}">{{ $hotkey->label() }}</label>
                        <input id="hotkey-{{ $hotkey->value }}" name="hotkeys[{{ $hotkey->value }}]" data-key maxlength="1" autocomplete="off" autocapitalize="off" spellcheck="false" value="{{ $errors->any() ? (is_string($old) ? $old : '') : $hotkeys[$hotkey->value] }}" @error("hotkeys.{$hotkey->value}") aria-invalid="true" @enderror>
                        @error("hotkeys.{$hotkey->value}")<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <p class="hint">Beim Schreiben in ein Textfeld sind die Tasten aus. Auf der Karte verschieben die Pfeiltasten den Ausschnitt.</p>
        </section>
        <div class="actions">
            <button class="button" type="submit">Speichern</button>
            <button class="button secondary" type="submit" name="reset" value="1" formnovalidate>Tasten zurücksetzen</button>
        </div>
    </form>
</x-layout>
