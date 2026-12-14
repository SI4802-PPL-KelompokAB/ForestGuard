@props(['title', 'icon' => 'clipboard'])

<div {{ $attributes->class(['fg-empty']) }}>
    <x-ui.contour />
    <x-ui.icon :name="$icon" :size="30" />
    <strong>{{ $title }}</strong>
    {{ $slot }}
</div>
