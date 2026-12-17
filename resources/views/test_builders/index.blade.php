<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-slate-800 dark:text-slate-200">
            {{ __('PEMBUAT SKENARIO') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 bg-emerald-50 border border-emerald-200 dark:bg-emerald-950/40 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300 px-4 py-3 rounded-xl flex items-center shadow-sm" role="alert">
                    <svg class="w-5 h-5 mr-3 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span class="text-sm font-medium">{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4 bg-rose-50 border border-rose-200 dark:bg-rose-950/40 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 px-4 py-3 rounded-xl flex items-center shadow-sm" role="alert">
                    <svg class="w-5 h-5 mr-3 text-rose-600 dark:text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span class="text-sm font-medium">{{ session('error') }}</span>
                </div>
            @endif

            <div class="overflow-hidden bg-white shadow-xl dark:bg-slate-800 sm:rounded-2xl p-6"
                 x-data="{
                     expanded: null,
                     activeModule: 'all',
                     searchQuery: ''
                 }">

                <!-- Header Atas & Aksi Global -->
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6 pb-6 border-b border-slate-100 dark:border-slate-700/60">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span>Daftar Skenario</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                {{ $builders->count() }} Skenario
                            </span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Pembuat skenario uji ERP otomatis dari direktori <code class="font-mono text-indigo-600 dark:text-indigo-400">tests-e2e/specs</code>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="w-full md:w-64 shrink-0">
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                </span>
                                <input type="text"
                                       x-model="searchQuery"
                                       placeholder="Cari skenario..."
                                       class="block w-full pl-9 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-[#5B58EB] focus:border-[#5B58EB]">
                            </div>
                        </div>

                        <a href="{{ route('test-builders.create') }}" data-turbo="true" class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-[#112C71] to-[#5B58EB] hover:opacity-95 text-white rounded-xl shadow-md hover:shadow-lg font-semibold text-xs uppercase tracking-widest transition-opacity">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            TAMBAH SKENARIO
                        </a>
                    </div>
                </div>

                @if($builders->isEmpty())
                    <div class="text-center py-12">
                        <svg class="w-16 h-16 mx-auto text-slate-300 dark:text-slate-600 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <h4 class="text-base font-medium text-slate-700 dark:text-slate-300">Belum ada test suite yang disinkronisasi</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Klik tombol Sinkronisasi untuk mendeteksi skenario dari direktori tests-e2e.</p>
                    </div>
                @else
                    @php
                        $modules = $builders->pluck('module')->unique()->filter()->values();
                    @endphp

                    <!-- Daftar Test Suites -->
                    <div class="space-y-3">
                        @foreach($builders as $builder)
                            <div class="border rounded-2xl overflow-hidden shadow-sm transition-all bg-white dark:bg-[#0A1930] border-slate-200 dark:border-slate-700/60"
                                 x-show="(activeModule === 'all' || activeModule === '{{ $builder->module }}') && ('{{ strtolower($builder->name) }} {{ strtolower($builder->module) }}'.includes(searchQuery.toLowerCase()) || searchQuery === '')">

                                <div class="w-full flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 bg-slate-50/80 dark:bg-slate-800/40 hover:bg-slate-100/80 dark:hover:bg-slate-800/70 transition-colors">

                                    <!-- Bagian Kiri: Ikon + Judul, Tags, File -->
                                    <div class="flex min-w-0 flex-1 items-center gap-3">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800/60">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="m10 13-2 2 2 2"/><path d="m14 17 2-2-2-2"/></svg>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                                <h4 class="max-w-full truncate text-sm font-bold text-slate-900 dark:text-slate-100" name="{{ $builder->name }}">
                                                    {{ $builder->name }}
                                                </h4>

                                                @if(is_array($builder->tags))
                                                    @foreach($builder->tags as $tag)
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono font-medium bg-[#5B58EB]/10 text-[#5B58EB] dark:bg-[#56E1E9]/10 dark:text-[#56E1E9]">
                                                            {{ $tag }}
                                                        </span>
                                                    @endforeach
                                                @endif
                                            </div>

                                            <div class="mt-1 flex min-w-0 items-center gap-1.5 text-slate-500 dark:text-slate-400">
                                                <span class="min-w-0 cursor-pointer truncate font-mono text-xs" name="tests-e2e/specs/{{ $builder->file_name }}">
                                                    {{ $builder->file_name }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Bagian Kanan: Tombol Aksi -->
                                    <div class="flex shrink-0 items-center justify-end gap-2">
                                        <!-- Tombol Edit (Kustom Skenario Pelanggan) -->
                                        <a href="{{ route('test-builders.edit', $builder) }}"
                                           data-turbo="false"
                                           class="p-1.5 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 rounded-xl transition-colors border border-indigo-200 dark:border-indigo-800/60"
                                           name="Lihat Kode Skenario">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"></path></svg>
                                        </a>

                                        <!-- Tombol Hapus (Kustom Skenario Pelanggan) -->
                                        <form action="{{ route('test-builders.destroy', $builder) }}" method="POST" class="inline-block m-0" onsubmit="return confirm('Apakah Anda yakin ingin menghapus skenario ini secara permanen dari server?');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="file" value="{{ $builder->name }}">
                                            <button type="submit" class="p-1.5 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-xl transition-colors border border-rose-200 dark:border-rose-800/60" name="Hapus Berkas Skenario">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"></path></svg>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
