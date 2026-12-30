@props(['amounts'])
@use(App\Enums\Unit)
@use(App\Support\Format)
<ul class="unit-list">
    @foreach (Unit::cases() as $unit)
        @if (($amounts[$unit->value] ?? 0) > 0)
            <li><x-unit-icon :unit="$unit" /><strong>{{ Format::number($amounts[$unit->value]) }}</strong> {{ $unit->label() }}</li>
        @endif
    @endforeach
</ul>
