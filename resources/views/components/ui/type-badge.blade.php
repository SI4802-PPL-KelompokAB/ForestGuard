@props(['name', 'code' => null])

@php
    $type = match (true) {
        str_contains(strtolower($name), 'kebakaran') => ['fire', 'KH'],
        str_contains(strtolower($name), 'logging'), str_contains(strtolower($name), 'penebangan') => ['log', 'PL'],
        str_contains(strtolower($name), 'satwa') => ['wild', 'SL'],
        str_contains(strtolower($name), 'degradasi') => ['deg', 'DL'],
        str_contains(strtolower($name), 'perambahan') => ['enc', 'PH'],
        default => ['dmg', 'KL'],
    };
@endphp

<span {{ $attributes->class(['fg-type']) }} style="--type-color: var(--t-{{ $type[0] }})" aria-hidden="true">{{ $code ?? $type[1] }}</span>
