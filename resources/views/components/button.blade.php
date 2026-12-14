@props(['type' => 'submit'])

<x-ui.btn :type="$type" variant="pri" {{ $attributes->class(['w-full']) }}>
    {{ $slot }}
</x-ui.btn>
