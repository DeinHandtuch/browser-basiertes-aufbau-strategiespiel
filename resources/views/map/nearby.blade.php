@use(App\Support\Format)
<h2>Dörfer im Umkreis</h2>
@if ($nearby->isEmpty())
    <p>Hier gibt es keine Dörfer.</p>
@else
    <table>
        <thead><tr><th scope="col">Dorf</th><th scope="col">Punkte</th><th scope="col">Entfernung</th></tr></thead>
        <tbody>
            @foreach ($nearby as ['village' => $village, 'distance' => $distance])
                <tr>
                    <th scope="row">
                        <a href="{{ route('map.village', $village->id) }}">{{ $village->name }}</a>
                        <small>{{ $village->x }}|{{ $village->y }}{{ $village->user ? " · {$village->user->name}" : '' }}</small>
                    </th>
                    <td>{{ Format::number($village->points) }}</td>
                    <td>{{ Format::decimal($distance) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="hint">Entfernung in Feldern, gemessen von {{ $home->name }}.</p>
@endif
