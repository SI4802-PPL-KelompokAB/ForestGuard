@props(['hot' => false])

<div {{ $attributes->class(['fg-card', 'fg-card--hot' => $hot]) }}>{{ $slot }}</div>
