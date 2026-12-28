@props(['name', 'image' => null])
{{-- Ohne Bild steht dort der Anfangsbuchstabe. --}}
@if ($image)
    <img class="avatar" src="{{ $image->url() }}" alt="Profilbild von {{ $name }}" width="96" height="96">
@else
    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
@endif
