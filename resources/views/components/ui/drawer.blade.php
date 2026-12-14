@props(['headingId', 'title'])

<dialog {{ $attributes->class(['fg-drawer']) }} aria-labelledby="{{ $headingId }}">
    <header><h2 id="{{ $headingId }}">{{ $title }}</h2></header>
    {{ $slot }}
</dialog>
