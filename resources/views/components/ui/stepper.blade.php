@props(['status', 'compact' => false])

@php
    $steps = [
        'Reported' => 'Dilaporkan',
        'Under Verification' => 'Dalam verifikasi',
        'Verified' => 'Terverifikasi',
        'Assigned' => 'Ditugaskan',
        'Investigation/Response' => 'Investigasi atau respons',
        'Monitoring' => 'Pemantauan',
        'Resolved' => 'Selesai',
    ];
    $rejected = $status === 'Rejected';
    $current = $rejected ? 1 : (array_search($status, array_keys($steps), true) ?: 0);
@endphp

<ol {{ $attributes->class(['fg-case-steps', 'fg-case-steps--compact' => $compact]) }} aria-label="Tahapan penanganan">
    @foreach (array_values($steps) as $index => $step)
        <li @if ($index === $current) aria-current="step" @endif
            data-stage="{{ $index < $current ? 'complete' : ($index === $current ? ($rejected ? 'rejected' : 'current') : 'pending') }}">
            <span>{{ $index === $current && $rejected ? 'Ditolak' : $step }}</span>
        </li>
    @endforeach
</ol>
