{{-- Was nur genug überlebende Späher melden. Braucht $found und $heading (h2 oder h3). --}}
@use(App\Enums\Building)
@isset($found['troops_away'])
    <{{ $heading }}>Truppen außerhalb</{{ $heading }}>
    @if ($found['troops_away']) <x-units :amounts="$found['troops_away']" /> @else <p>Keine Truppen.</p> @endif
@endisset
@isset($found['buildings'])
    <{{ $heading }}>Gebäude</{{ $heading }}>
    <ul class="unit-list">
        @foreach (Building::cases() as $building)
            @isset($found['buildings'][$building->value])
                <li>{{ $building->label() }} <strong>{{ $found['buildings'][$building->value] }}</strong></li>
            @endisset
        @endforeach
    </ul>
@endisset
