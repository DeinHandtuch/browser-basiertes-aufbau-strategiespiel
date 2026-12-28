@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ is_array(old($name)) ? $value : old($name, $value) }}" @endif
        @if ($hint || $errors->has($name)) aria-describedby="{{ $name }}-info" @endif
        @error($name) aria-invalid="true" @enderror
        {{ $attributes }}>
    @if ($errors->has($name))
        <p class="error" id="{{ $name }}-info">{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p class="hint" id="{{ $name }}-info">{{ $hint }}</p>
    @endif
</div>
