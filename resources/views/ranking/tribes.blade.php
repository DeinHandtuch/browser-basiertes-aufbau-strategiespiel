@use(App\Support\Format)
<x-layout title="Rangliste der Stämme">
    @include('ranking.head', ['tab' => 'tribes'])
    <section class="card ranking">
        @if ($rows->isEmpty())
            <p>Kein Stamm gefunden.</p>
        @else
            <table>
                <thead><tr><th scope="col">Platz</th><th scope="col">Stamm</th><th scope="col">Mitglieder</th><th scope="col">Punkte</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr @class(['me' => $row->id === $own?->id])>
                            <td>{{ $row->place }}</td>
                            <th scope="row"><a href="{{ route('tribe.show', $row->id) }}">{{ $row->name }}</a><small>[{{ $row->tag }}]</small></th>
                            <td>{{ $row->members }}</td>
                            <td>{{ Format::number($row->points) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-pager :pages="$rows" />
        @endif
    </section>
</x-layout>
