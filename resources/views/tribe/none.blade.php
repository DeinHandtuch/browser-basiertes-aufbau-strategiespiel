<x-layout title="Stamm">
    <h1>Stamm</h1>
    <div class="stack">
        @include('tribe.invitations')
        <section class="card">
            <h2>Stamm gründen</h2>
            <p>Du gehörst noch keinem Stamm an. Gründe einen eigenen oder lass dich einladen. Andere Stämme findest du in der <a href="{{ route('ranking.tribes') }}">Rangliste</a>.</p>
            <form method="post" action="{{ route('tribe.store') }}">
                @csrf
                <x-field name="name" label="Name" minlength="3" maxlength="30" required />
                <x-field name="tag" label="Kürzel" minlength="2" maxlength="6" hint="2 bis 6 Buchstaben oder Ziffern" required />
                <x-textarea name="description" label="Beschreibung (freiwillig)" />
                <button class="button" type="submit">Gründen</button>
            </form>
        </section>
    </div>
</x-layout>
