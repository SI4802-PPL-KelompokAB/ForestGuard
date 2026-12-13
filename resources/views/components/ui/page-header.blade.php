@props(['title', 'hero' => true, 'subtitle' => null])

<header {{ $attributes->class(['fg-hero' => $hero, 'fg-filter' => ! $hero]) }}>
    @if ($hero)
        <x-ui.contour />
    @endif
    <div>
        <h1>{{ $title }}</h1>
        @if ($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
        {{ $slot }}
    </div>
    @isset($actions)
        <div class="fg-filter">{{ $actions }}</div>
    @endisset
</header>
