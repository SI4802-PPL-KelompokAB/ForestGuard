@extends('layouts.app')

@section('title', 'Detail Sinkronisasi - ForestGuard')

@section('content')
<div class="space-y-4">
    <a href="{{ route('sync.index') }}" class="text-sm font-semibold text-forest-700 underline">Kembali ke Sync Center</a>
    <x-card>
        <h1 class="text-xl font-bold text-slate-900">Detail Sinkronisasi</h1>
        <dl class="mt-5 grid gap-4 sm:grid-cols-2">
            <div><dt class="text-xs uppercase text-slate-500">Jenis data</dt><dd class="mt-1 font-semibold">{{ $record->entity_type }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Client UUID</dt><dd class="mt-1 break-all font-mono text-sm">{{ $record->client_uuid }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Status</dt><dd class="mt-1 font-semibold">{{ $record->status->value }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Percobaan</dt><dd class="mt-1 font-semibold">{{ $record->attempts }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Dibuat</dt><dd class="mt-1">{{ $record->created_at?->format('d M Y H:i:s') }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Sinkronisasi</dt><dd class="mt-1">{{ $record->synced_at?->format('d M Y H:i:s') ?? '-' }}</dd></div>
        </dl>
        @if ($record->error_message)
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $record->error_message }}</div>
        @endif
        @if ($record->status->value === 'failed')
            <form method="POST" action="{{ route('sync.retry', $record) }}" class="mt-5">@csrf<button class="rounded-lg bg-forest-700 px-4 py-2 text-sm font-semibold text-white">Coba Lagi</button></form>
        @endif
        <pre class="mt-5 overflow-x-auto rounded-lg bg-slate-950 p-4 text-xs text-slate-100">{{ json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </x-card>
</div>
@endsection
