<x-layout title="Neues Passwort">
    <section class="card narrow">
        <h1>Neues Passwort</h1>
        <form method="post" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="email" label="E-Mail-Adresse" type="email" :value="$email" autocomplete="email" required />
            <x-field name="password" label="Neues Passwort" type="password" hint="Mindestens 10 Zeichen" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Passwort wiederholen" type="password" autocomplete="new-password" required />
            <button class="button wide" type="submit">Passwort speichern</button>
        </form>
    </section>
</x-layout>
