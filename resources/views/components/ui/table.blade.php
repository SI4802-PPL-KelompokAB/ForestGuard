@props(['label'])

<div {{ $attributes->class(['fg-scroll-table']) }} tabindex="0" role="region" aria-label="{{ $label }}">{{ $slot }}</div>
