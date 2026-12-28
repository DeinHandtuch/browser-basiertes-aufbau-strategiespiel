<x-layout title="Passwort vergessen">
    <section class="card narrow">
        <h1>Passwort vergessen</h1>
        <p>Wir schicken dir einen Link, mit dem du ein neues Passwort festlegst.</p>
        <form method="post" action="{{ route('password.email') }}">
            @csrf
            <x-field name="email" label="E-Mail-Adresse" type="email" autocomplete="email" required autofocus />
            <button class="button wide" type="submit">Link anfordern</button>
        </form>
        <p class="aside"><a href="{{ route('login') }}">Zurück zur Anmeldung</a></p>
    </section>
</x-layout>
