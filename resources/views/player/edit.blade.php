<x-layout title="Profil bearbeiten" script="profile">
    <section class="card profile-form">
        <h1>Dein Profil in {{ $world->name }}</h1>
        <p>Alle Spieler dieser Welt können es sehen. In jeder Welt hast du ein eigenes Profil.</p>
        <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="image">Profilbild</label>
                <div class="picture">
                    <x-avatar :name="auth()->user()->name" :image="$profile->image" />
                    <canvas class="avatar" width="256" height="256" hidden role="img" aria-label="Vorschau des neuen Profilbilds"></canvas>
                    <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="image-info" @error('image') aria-invalid="true" @enderror>
                </div>
                @error('image')
                    <p class="error" id="image-info">{{ $message }}</p>
                @else
                    <p class="hint" id="image-info" data-info>Das Bild wird quadratisch zugeschnitten und verkleinert.</p>
                @enderror
            </div>
            @if ($profile->image)
                <label class="check"><input type="checkbox" name="remove_image" value="1"> Profilbild entfernen</label>
            @endif
            <x-textarea name="description" label="Beschreibung" :value="$profile->description" rows="8" :maxlength="$maxText" />
            <div class="actions">
                <button class="button" type="submit">Speichern</button>
                <a class="button secondary" href="{{ route('player', auth()->id()) }}">Abbrechen</a>
            </div>
        </form>
    </section>
</x-layout>
