<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center space-x-3">
            <a href="{{ route('testbuilders.index') }}" data-turbo="true"
                class="p-2 text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                title="Kembali">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path>
                </svg>
            </a>
            <div>
                <h2 class="text-xl font-bold leading-tight text-slate-800 dark:text-slate-100">Tambah Skenario (Pembuat
                    Skenario)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Susun langkah test dari dropdown. Kode Playwright
                    dibuat otomatis.</p>
            </div>
        </div>
    </x-slot>

    @include('test_builders._form', [
        'formAction' => route('testbuilders.store'),
        'method' => 'POST',
    ])
</x-app-layout>