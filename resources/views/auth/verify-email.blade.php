<x-layout title="E-Mail bestätigen">
    <section class="card narrow">
        <h1>Fast geschafft</h1>
        <p>Klicke auf den Link in der E-Mail an <strong>{{ auth()->user()->email }}</strong>. Danach kannst du spielen.</p>
        <form method="post" action="{{ route('verification.send') }}">
            @csrf
            <button class="button secondary wide" type="submit">E-Mail erneut senden</button>
        </form>
    </section>
</x-layout>
