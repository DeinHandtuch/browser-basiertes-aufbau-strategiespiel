@props(['name', 'label', 'value' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" maxlength="{{ config('game.social.max_text') }}" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-info" @enderror {{ $attributes }}>{{ is_array(old($name)) ? $value : old($name, $value) }}</textarea>
    @error($name)
        <p class="error" id="{{ $name }}-info">{{ $message }}</p>
    @enderror
</div>
