<x-layout title="Rundmeldungen">
    <h1>Rundmeldungen</h1>
    <section class="card">
        @forelse ($announcements as $announcement)
            <article class="post">
                <header><strong>{{ $announcement->subject }}</strong><small><x-when :time="$announcement->created_at" /></small></header>
                <p class="text">{{ $announcement->body }}</p>
            </article>
        @empty
            <p>Bisher gab es keine Rundmeldungen.</p>
        @endforelse
        <x-pager :pages="$announcements" back="Neuere" next="Ältere" />
    </section>
</x-layout>
