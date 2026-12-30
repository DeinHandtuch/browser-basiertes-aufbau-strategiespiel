@props(['id', 'label'])
{{-- Kästchen in einer Liste mit <x-selection> --}}
<label class="pick"><input type="checkbox" name="ids[]" value="{{ $id }}" form="auswahl" autocomplete="off"><span class="sr-only">Auswählen: {{ $label }}</span></label>
