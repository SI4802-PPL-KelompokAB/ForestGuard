@props(['name', 'label'])

<div {{ $attributes->class(['fg-field']) }}>
    <label for="{{ $name }}">{{ $label }}</label>
    {{ $slot }}
    @error($name)
        <p class="fg-field__error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
