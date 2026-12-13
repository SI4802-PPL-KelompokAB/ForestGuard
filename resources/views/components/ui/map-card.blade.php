@props(['label'])

<section {{ $attributes->class(['fg-card', 'fg-map']) }} data-map-card aria-label="{{ $label }}">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2>{{ $label }}</h2>
        <x-ui.btn class="fg-icon-btn" aria-label="Peta layar penuh" data-map-fullscreen><x-ui.icon name="expand" /></x-ui.btn>
    </div>
    {{ $slot }}
</section>
