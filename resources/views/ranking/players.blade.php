@use(App\Support\Format)
<x-layout title="Rangliste">
    @include('ranking.head', ['tab' => 'players'])
    <section class="card ranking">
        @if ($rows->isEmpty())
            <p>Kein Spieler gefunden.</p>
        @else
            <table>
                <thead><tr><th scope="col">Platz</th><th scope="col">Spieler</th><th scope="col">Dörfer</th><th scope="col">Punkte</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr @class(['me' => $row->id === $own?->id])>
                            <td>{{ $row->place }}</td>
                            <th scope="row"><a href="{{ route('player', $row->id) }}">{{ $row->name }}</a>@if ($row->tag) <small><a href="{{ route('tribe.show', $row->tribe_id) }}">[{{ $row->tag }}]</a></small>@endif</th>
                            <td>{{ $row->villages }}</td>
                            <td>{{ Format::number($row->points) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-pager :pages="$rows" />
        @endif
    </section>
</x-layout>
