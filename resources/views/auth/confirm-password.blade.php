<x-layout title="Passwort bestätigen">
    <section class="card narrow">
        <h1>Passwort bestätigen</h1>
        <p>Dieser Bereich ist besonders geschützt. Gib dein Passwort noch einmal ein.</p>
        <form method="post" action="{{ route('password.confirm') }}">
            @csrf
            <x-field name="password" label="Passwort" type="password" autocomplete="current-password" required autofocus />
            <button class="button wide" type="submit">Weiter</button>
        </form>
    </section>
</x-layout>
