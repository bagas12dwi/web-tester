<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('test-builders.index') }}" aria-label="Kembali"
               class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div>
                <h2 class="text-xl font-bold text-slate-800 dark:text-slate-100">Buat Skenario</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Susun langkah test tanpa koding. Sistem membuat file .spec.ts otomatis</p>
            </div>
        </div>
    </x-slot>

    @include('test_builders._form', [
        'formAction' => route('test-builders.store'),
    ])
</x-app-layout>
