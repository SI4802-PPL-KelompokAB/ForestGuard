@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
])

@php
    $isPassword = $type === 'password';
@endphp

<x-ui.form-field :name="$name" :label="$label">
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ $isPassword ? '' : old($name, $value) }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->class(['block w-full rounded-lg border border-[var(--control-line)] bg-raised px-3 py-2']) }}
    >
</x-ui.form-field>
