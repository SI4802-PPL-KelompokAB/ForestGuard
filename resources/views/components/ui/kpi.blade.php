@props(['label', 'value', 'hot' => false])

<x-ui.card :hot="$hot" {{ $attributes->class(['fg-kpi']) }}>
    <p class="fg-kpi__label">{{ $label }}</p>
    <p class="fg-kpi__value" data-kpi-value>{{ $value }}</p>
    {{ $slot }}
</x-ui.card>
