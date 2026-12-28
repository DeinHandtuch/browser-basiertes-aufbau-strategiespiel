<x-layout title="Anmelden">
    <section class="card narrow">
        <h1>Anmelden</h1>
        <form method="post" action="{{ route('login') }}">
            @csrf
            <x-field name="email" label="E-Mail-Adresse" type="email" autocomplete="email" required autofocus />
            <x-field name="password" label="Passwort" type="password" autocomplete="current-password" required />
            <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Angemeldet bleiben</label>
            <button class="button wide" type="submit">Anmelden</button>
        </form>
        <p class="aside"><a href="{{ route('password.request') }}">Passwort vergessen?</a></p>
        <p class="aside">Noch kein Konto? <a href="{{ route('register') }}">Registrieren</a></p>
    </section>
</x-layout>
