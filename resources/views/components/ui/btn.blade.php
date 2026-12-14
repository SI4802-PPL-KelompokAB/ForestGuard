@props(['href' => null, 'variant' => 'default', 'size' => 'md', 'type' => 'button'])

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class(['fg-btn', 'fg-btn--'.$variant, 'fg-btn--'.$size]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class(['fg-btn', 'fg-btn--'.$variant, 'fg-btn--'.$size]) }}>{{ $slot }}</button>
@endif
