@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="fg-hero flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <x-ui.contour />
        <div>
            <h1 class="text-2xl font-bold text-forest-950">Notifikasi</h1>
            <p dusk="notification-unread-count" class="mt-1 text-sm text-slate-600">{{ $unreadNotificationCount }} belum dibaca</p>
        </div>
        @if ($unreadNotificationCount > 0)
            <form method="POST" action="{{ route('notifications.mark-all-read') }}" dusk="mark-all-read-form">
                @csrf
                <button type="submit"
                        dusk="mark-all-read"
                        class="rounded-lg bg-forest-700 px-4 py-2 text-sm font-semibold text-white hover:bg-forest-800">
                    Tandai semua dibaca
                </button>
            </form>
        @endif
    </div>

    @if (session('error'))
        <div dusk="notification-error" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if ($notifications->isEmpty())
        <div dusk="notification-empty" class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p class="font-semibold text-slate-700">Belum ada notifikasi</p>
            <p class="mt-1 text-sm text-slate-500">Notifikasi baru akan muncul di sini.</p>
        </div>
    @else
        <div class="space-y-3">
            @foreach ($notifications as $notification)
                <form method="POST"
                      action="{{ route('notifications.open', $notification->id) }}"
                      dusk="notification-item-form-{{ $notification->id }}">
                    @csrf
                    <button type="submit"
                            dusk="notification-item-{{ $notification->id }}"
                            class="flex w-full items-start justify-between gap-4 rounded-xl border p-4 text-left transition hover:border-forest-300 hover:bg-forest-50/40 {{ $notification->is_read ? 'border-slate-200 bg-white' : 'border-forest-200 bg-forest-50/70' }}">
                        <span class="flex min-w-0 flex-1 items-start gap-3">
                            @unless ($notification->is_read)
                                <span class="mt-0.5 shrink-0 rounded-full bg-forest-700 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Baru</span>
                            @else
                                <span class="mt-0.5 shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-slate-600">Dibaca</span>
                            @endunless
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-slate-900">{{ $notification->data['message'] ?? $notification->data['status'] ?? 'Ada pembaruan terkait kasus.' }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $notification->created_at?->timezone(config('app.timezone'))->diffForHumans() }}</span>
                            </span>
                        </span>
                        <span aria-hidden="true" class="text-slate-400">›</span>
                    </button>
                </form>
            @endforeach
        </div>

        <div>{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
