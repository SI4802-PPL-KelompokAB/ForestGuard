{{-- PBI-04: Tampilan halaman master data Admin. --}}
@php
    $masterTabs = [
        [
            'label' => 'Kawasan Hutan',
            'href' => route('admin.master.forest-areas.index'),
            'active' => 'admin.master.forest-areas.*',
        ],
        [
            'label' => 'Checkpoint',
            'href' => route('admin.master.checkpoints.index'),
            'active' => 'admin.master.checkpoints.*',
        ],
        [
            'label' => 'Tipe Insiden',
            'href' => route('admin.master.incident-types.index'),
            'active' => 'admin.master.incident-types.*',
        ],
        [
            'label' => 'Tingkat Risiko',
            'href' => route('admin.master.risk-levels.index'),
            'active' => 'admin.master.risk-levels.*',
        ],
        [
            'label' => 'Status Kasus (Read-Only)',
            'href' => route('admin.master.case-statuses.index'),
            'active' => 'admin.master.case-statuses.*',
        ],
    ];
@endphp

<nav class="mb-6" aria-label="Data master">
    <x-ui.tabs>
        @foreach ($masterTabs as $tab)
            <a href="{{ $tab['href'] }}" @if (request()->routeIs($tab['active'])) aria-current="page" @endif>
                {{ $tab['label'] }}
            </a>
        @endforeach
    </x-ui.tabs>
</nav>
