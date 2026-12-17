<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-slate-800 dark:text-slate-200">
            {{ __('PEMBUAT SKENARIO') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">

            @php
                // Kelas ditulis lengkap agar terbaca Tailwind (jangan disusun dinamis)
                $flash = [
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/40 dark:border-emerald-800/60 dark:text-emerald-300',
                    'warning' => 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-950/40 dark:border-amber-800/60 dark:text-amber-300',
                    'error' => 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/40 dark:border-rose-800/60 dark:text-rose-300',
                ];
            @endphp
            @foreach ($flash as $type => $classes)
                @if (session($type))
                    <div class="mb-4 border px-4 py-3 rounded-xl shadow-sm text-sm font-medium {{ $classes }}" role="alert">
                        {{ session($type) }}
                    </div>
                @endif
            @endforeach

            <div class="overflow-hidden bg-white shadow-xl dark:bg-slate-800 sm:rounded-2xl p-6">
                <div
                    class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6 pb-6 border-b border-slate-100 dark:border-slate-700/60">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100">Skenario dari Form</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            File hasil: <code
                                class="font-mono text-indigo-600 dark:text-indigo-400">tests-e2e/specs/builder-*.spec.ts</code>.
                            Jangan diedit manual. Akan tertimpa saat disimpan ulang dari form.
                        </p>
                    </div>
                    <a href="{{ route('testbuilders.create') }}" data-turbo="true"
                        class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-[#112C71] to-[#5B58EB] hover:opacity-95 text-white rounded-xl shadow-md font-semibold text-xs uppercase tracking-widest transition-opacity">
                        Tambah Skenario
                    </a>
                </div>

                <!-- <details class="mb-6 rounded-xl border border-slate-200 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-900/40 p-4 text-sm text-slate-700 dark:text-slate-300">
                        <summary class="cursor-pointer font-semibold">Cara pakai singkat</summary>
                        <ol class="mt-3 list-decimal list-inside space-y-1 text-xs leading-relaxed">
                            <li>Klik <b>Tambah Skenario</b>. Isi nama dan tag (contoh <code class="font-mono">@purchasing @smoke</code>).</li>
                            <li>Klik <b>+ Tambah langkah</b>. Pilih aksi, lalu isi kolom yang muncul. Urutan diatur dengan panah naik/turun.</li>
                            <li>Pakai teks yang terlihat di layar (tulisan tombol, label kolom). Tidak perlu selector CSS.</li>
                            <li>Tulis <code class="font-mono">{waktu}</code> di isian agar diganti angka unik, contoh <code class="font-mono">E2E-{waktu}</code>.</li>
                            <li>Klik <b>Lihat kode</b> untuk memeriksa hasilnya. Klik <b>Simpan</b> untuk membuat file test.</li>
                            <li>Jalankan dari menu <b>Jalankan Test</b>. Pilih skenario Anda di daftar test.</li>
                        </ol>
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Aksi kelompok <b>ERP</b> khusus komponen ERP: Select2, modal tabel, popup sukses, dan simpan nilai ke variabel.</p>
                    </details> -->

                @if ($builders->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400 py-8 text-center">Belum ada skenario. Klik "Tambah
                        Skenario".</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr
                                    class="text-left text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-700/60">
                                    <th class="py-3 pr-4">Nama</th>
                                    <th class="py-3 pr-4">Tag</th>
                                    <th class="py-3 pr-4">File</th>
                                    <th class="py-3 pr-4">Langkah</th>
                                    <th class="py-3 pr-4">Pembuat</th>
                                    <th class="py-3 pr-4">Diperbarui</th>
                                    <th class="py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-slate-100 dark:divide-slate-700/60 text-slate-700 dark:text-slate-300">
                                @foreach ($builders as $b)
                                    <tr>
                                        <td class="py-3 pr-4 font-semibold">{{ $b->name }}</td>
                                        <td class="py-3 pr-4 font-mono text-xs">{{ $b->tags }}</td>
                                        <td class="py-3 pr-4 font-mono text-xs">{{ $b->file_name }}</td>
                                        <td class="py-3 pr-4">{{ count($b->steps ?? []) }}</td>
                                        <td class="py-3 pr-4">{{ $b->user->name ?? '-' }}</td>
                                        <td class="py-3 pr-4 whitespace-nowrap">{{ $b->updated_at?->format('d M Y H:i') }}</td>
                                        <td class="py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('testbuilders.edit', $b) }}" data-turbo="true"
                                                class="inline-flex px-3 py-1.5 text-xs font-semibold text-[#5B58EB] bg-[#5B58EB]/10 hover:bg-[#5B58EB]/20 rounded-lg transition-colors">Ubah</a>
                                            <form action="{{ route('testbuilders.destroy', $b) }}" method="POST"
                                                data-turbo="false" class="inline-block m-0"
                                                onsubmit="return confirm('Hapus skenario ini beserta file spec-nya?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-3 py-1.5 text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-950/70 rounded-lg transition-colors">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>