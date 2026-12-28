@props(['resource', 'amount'])
<span><img src="/img/{{ $resource->value }}.svg" alt="{{ $resource->label() }}" width="18" height="18">{{ App\Support\Format::number($amount) }}</span>
