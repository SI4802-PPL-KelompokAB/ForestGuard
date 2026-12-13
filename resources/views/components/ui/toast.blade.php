@props(['error' => false, 'message'])

<div id="app-toast" role="status" aria-live="polite" class="fg-toast">
    <x-ui.card :hot="$error">
        <p class="font-semibold">{{ $error ? 'Perhatian' : 'Berhasil' }}</p>
        <p class="mt-1">{{ $message }}</p>
        <x-ui.btn data-toast-close class="mt-2" size="sm">Tutup</x-ui.btn>
    </x-ui.card>
</div>
