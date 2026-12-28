<x-layout title="Registrieren">
    <section class="card narrow">
        <h1>Konto anlegen</h1>
        <form method="post" action="{{ route('register') }}">
            @csrf
            <x-field name="name" label="Spielername" hint="3 bis 20 Zeichen, für alle sichtbar" autocomplete="username" maxlength="20" required autofocus />
            <x-field name="email" label="E-Mail-Adresse" type="email" autocomplete="email" required />
            <x-field name="password" label="Passwort" type="password" hint="Mindestens 10 Zeichen" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Passwort wiederholen" type="password" autocomplete="new-password" required />
            <button class="button wide" type="submit">Registrieren</button>
        </form>
        <p class="aside">Schon dabei? <a href="{{ route('login') }}">Anmelden</a></p>
    </section>
</x-layout>
