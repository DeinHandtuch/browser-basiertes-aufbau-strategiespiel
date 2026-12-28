@props(['resources'])
@use(App\Enums\Resource)
@use(App\Support\Format)
<ul class="cost">
    @foreach (Resource::cases() as $resource)
        <li><img src="/img/{{ $resource->value }}.svg" alt="{{ $resource->label() }}" width="18" height="18">{{ Format::number($resources[$resource->value] ?? 0) }}</li>
    @endforeach
</ul>
