{{-- Bild und Beschreibung einzeln löschen. Braucht $player und $profile. --}}
<div class="inline clear-profile">
    @foreach (['image' => ['Bild löschen', $profile->image !== null], 'text' => ['Beschreibung löschen', $profile->description !== null]] as $part => [$label, $there])
        @if ($there)
            <form method="post" action="{{ route('admin.profile.clear', [$player->id, $profile->world_id]) }}">@csrf<input type="hidden" name="part" value="{{ $part }}"><button class="button danger" type="submit">{{ $label }}</button></form>
        @endif
    @endforeach
</div>
