@props(['variant' => 'card'])

<span {{ $attributes->class(['fg-sync']) }} data-connectivity-badge data-variant="{{ $variant }}" data-state="online">
    <span data-connectivity-dot aria-hidden="true"></span>
    <span data-connectivity-text>Online</span>
</span>
