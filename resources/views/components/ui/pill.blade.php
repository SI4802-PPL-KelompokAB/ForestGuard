@props(['tone' => 'default'])

<span {{ $attributes->class(['fg-pill', 'fg-pill--'.$tone]) }}>{{ $slot }}</span>
