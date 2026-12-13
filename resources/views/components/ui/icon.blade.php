@props(['name', 'size' => 20])

<svg {{ $attributes->class(['fg-icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('trees') <path d="M10 10v.2A3 3 0 0 0 9 16H5a3 3 0 0 1-.7-5.9L7 4l2.1 5M7 16v5m9-5h3a3 3 0 0 0 .4-6L16 3l-3.4 7a3 3 0 0 0 .4 6h3m0 0v5" /> @break
        @case('home') <path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 21v-7h6v7" /> @break
        @case('map') <path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15m6-12v15" /> @break
        @case('compass') <circle cx="12" cy="12" r="9" /><path d="m16 8-2.5 5.5L8 16l2.5-5.5z" /> @break
        @case('clipboard') <rect x="5" y="4" width="14" height="17" rx="2" /><path d="M9 4V2h6v2M9 11h6m-6 5h6" /> @break
        @case('plus') <path d="M12 5v14M5 12h14" /> @break
        @case('sync') <path d="M20 7v5h-5M4 17v-5h5m-4.2-3a8 8 0 0 1 13-3L20 9M4 15l2.2 3a8 8 0 0 0 13-3" /> @break
        @case('chart') <path d="M3 3v18h18M8 16v-3m5 3V8m5 8v-6" /> @break
        @case('file') <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Zm0 0v6h6M8 13h8m-8 4h6" /> @break
        @case('cluster') <rect x="8" y="3" width="8" height="6" rx="1" /><rect x="2" y="15" width="8" height="6" rx="1" /><rect x="14" y="15" width="8" height="6" rx="1" /><path d="M12 9v3m-6 3v-3h12v3" /> @break
        @case('users') <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8" /><circle cx="9" cy="7" r="4" /> @break
        @case('database') <ellipse cx="12" cy="5" rx="8" ry="3" /><path d="M4 5v14a8 3 0 0 0 16 0V5M4 12a8 3 0 0 0 16 0" /> @break
        @case('bell') <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" /> @break
        @case('sun') <circle cx="12" cy="12" r="4" /><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5" /> @break
        @case('moon') <path d="M20.9 13.3A9 9 0 0 1 10.7 3.1 9 9 0 1 0 20.9 13.3Z" /> @break
        @case('arrow-right') <path d="M5 12h14m-7-7 7 7-7 7" /> @break
        @case('arrow-left') <path d="M19 12H5m7 7-7-7 7-7" /> @break
        @case('log-out') <path d="M10 17l5-5-5-5m5 5H3m9-9h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" /> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16" /> @break
        @case('x') <path d="m6 6 12 12M18 6 6 18" /> @break
        @case('wifi-off') <path d="M2 2l20 20M8.5 16a5 5 0 0 1 5.5-.7M5 12a10 10 0 0 1 3-1.8M2 8.8a15 15 0 0 1 3.5-2.2m4.8-1.5A15 15 0 0 1 22 8.8m-5 2A10 10 0 0 1 19 12m-7 7h.01" /> @break
        @case('camera') <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z" /><circle cx="12" cy="13" r="3" /> @break
        @case('shield') <path d="M12 22s7-3 7-10V5l-7-3-7 3v7c0 7 7 10 7 10z" /> @break
        @case('crosshair') <circle cx="12" cy="12" r="7" /><path d="M12 2v6m0 8v6M2 12h6m8 0h6" /> @break
        @case('expand') <path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5" /> @break
        @case('check') <path d="m5 12 4 4L19 6" /> @break
    @endswitch
</svg>
