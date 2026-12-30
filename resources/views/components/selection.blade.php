@props(['action', 'newest', 'hint', 'more' => false, 'fields' => []])
{{-- Leiste über einer Liste zum Ankreuzen. Die Kästchen darin brauchen name="ids[]" und form="auswahl". --}}
<form class="report-actions" id="auswahl" method="post" action="{{ $action }}" data-select>
    @csrf
    @foreach ($fields as $name => $value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endforeach
    <label class="check" hidden><input type="checkbox" data-all autocomplete="off"> Alle auf dieser Seite</label>
    <button class="button secondary" type="submit" data-delete>Auswahl löschen</button>
</form>
{{ $slot }}
@if ($more)
    <details class="delete-all">
        <summary>Alle löschen</summary>
        <p>{{ $hint }} Das lässt sich nicht rückgängig machen.</p>
        <form method="post" action="{{ $action }}">
            @csrf
            @foreach ($fields as $name => $value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endforeach
            <input type="hidden" name="until" value="{{ $newest }}">
            <button class="button danger" type="submit">Wirklich alle löschen</button>
        </form>
    </details>
@endif
