@props(['title', 'amounts', 'lost', 'label' => 'Truppen'])
@use(App\Enums\Unit)
@use(App\Support\Format)
<h2>{{ $title }}</h2>
@if (array_filter($amounts))
    <table>
        <thead><tr><th scope="col">Einheit</th><th scope="col">{{ $label }}</th><th scope="col">Verluste</th></tr></thead>
        <tbody>
            @foreach (Unit::cases() as $unit)
                @if (($amounts[$unit->value] ?? 0) > 0)
                    <tr>
                        <th scope="row"><x-unit-icon :unit="$unit" />{{ $unit->label() }}</th>
                        <td>{{ Format::number($amounts[$unit->value]) }}</td>
                        <td>{{ Format::number($lost[$unit->value] ?? 0) }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
@else
    <p>Keine Truppen.</p>
@endif
