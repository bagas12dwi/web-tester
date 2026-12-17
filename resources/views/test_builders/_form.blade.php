{{-- Form bersama untuk create dan edit. Butuh: $actions, $builderConfig, $formAction. Opsional: $isEdit --}}
@push('head')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/drawflow@0.0.60/dist/drawflow.min.css">
    <script src="https://cdn.jsdelivr.net/npm/drawflow@0.0.60/dist/drawflow.min.js"></script>
@endpush

@php
    $isEdit = $isEdit ?? false;

    $inputClass = 'block h-9 w-full min-w-0 py-1.5 text-sm rounded-xl border border-slate-200 bg-slate-50 text-slate-800 focus:border-[#5B58EB] focus:ring-1 focus:ring-[#5B58EB] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200';
    $stepInputClass = str_replace(['bg-slate-50', 'dark:bg-slate-900'], ['bg-white', 'dark:bg-slate-800'], $inputClass);

    $secondaryButton = 'inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-slate-100 px-4 text-xs font-semibold uppercase tracking-widest text-slate-600 hover:bg-slate-200 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-700/60 dark:text-slate-300 dark:hover:bg-slate-700';
@endphp

<div class="sk px-4 py-6 text-slate-800 dark:text-slate-200 sm:px-6 lg:px-8" x-data="skenarioBuilder({{ \Illuminate\Support\Js::from($builderConfig) }})">
    <form method="POST" action="{{ $formAction }}" @submit="handleSubmit($event)"
          style="max-width: 60rem;"
          class="mx-auto w-full space-y-5 rounded-2xl border border-slate-100 bg-white p-6 shadow-xl dark:border-slate-800/60 dark:bg-[#0A1930] sm:p-8">
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                <ul class="list-inside list-disc space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Metadata --}}
        <div class="grid gap-4 border-b border-slate-100 pb-6 dark:border-slate-800/60 sm:grid-cols-2">
            <div>
                <label for="file-name" class="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                    <span>Nama Berkas (File Name)</span>
                    @if ($isEdit)
                        <span class="rounded-md bg-slate-200 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">Terkunci</span>
                    @else
                        <span class="text-rose-500" aria-hidden="true">*</span>
                    @endif
                </label>
                <div class="relative flex items-center">
                    <input id="file-name" type="text" x-model.trim="fileName" required maxlength="100"
                           pattern="[A-Za-z0-9_\-]+(\.spec\.ts)?" title="{{ $isEdit ? 'Nama berkas tidak bisa diubah' : 'Hanya huruf, angka, - dan _ (boleh diakhiri .spec.ts)' }}"
                           autocomplete="off" spellcheck="false" placeholder="contoh: modul-baru.spec.ts"
                           aria-describedby="file-name-help" @readonly($isEdit)
                           class="{{ $inputClass }} sk-tags font-mono {{ $isEdit ? 'sk-locked' : '' }}">
                    @if ($isEdit)
                        <svg class="sk-name-icon pointer-events-none text-slate-500 dark:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect x="5" y="11" width="14" height="10" rx="2" />
                            <path stroke-linecap="round" d="M8 11V7a4 4 0 018 0v4" />
                        </svg>
                    @endif
                </div>
                <p id="file-name-help" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    @if ($isEdit)
                        Nama berkas tidak bisa diubah. Menyimpan akan menimpa file ini.
                    @else
                        Ekstensi <code class="font-mono font-semibold text-[#5B58EB] dark:text-[#56E1E9]">.spec.ts</code> akan ditambahkan otomatis jika Anda tidak menuliskannya.
                    @endif
                </p>
            </div>

            <div>
                <label for="tag-input" class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-200">Tag</label>
                <input id="tag-input" type="text" x-model="tagText" x-effect="$el.setCustomValidity(tagError)"
                       @keydown.enter.prevent :aria-invalid="tagError !== ''" autocomplete="off"
                       placeholder="@smoke @purchasing" class="{{ $inputClass }} sk-tags">
                <p x-show="tagError" x-text="tagError" role="alert" style="display: none;"
                   class="mt-1 text-sm text-red-600 dark:text-red-400"></p>
            </div>

            <div class="col-span-full">
                <label for="name" class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-200">Nama Skenario</label>
                <div class="relative flex items-center">
                    <input id="name" type="text" name="name" x-model="name" required maxlength="255"
                           placeholder="Buat Order Pembelian" class="{{ $inputClass }} sk-name">
                    <svg class="sk-name-icon text-slate-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20h4L19.3 8.7a2.5 2.5 0 00-3.6-3.6L4 16v4z" />
                    </svg>
                </div>
            </div>
        </div>

        {{-- Langkah --}}
        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Langkah-Langkah Skenario</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400"
                       x-text="mode === 'flow' ? 'Susun kotak dari atas ke bawah, lalu hubungkan panahnya' : 'Seret untuk mengatur ulang'">Seret untuk mengatur ulang</p>
                </div>

                <div class="sk-mode-switch" role="group" aria-label="Mode tampilan langkah">
                    <button type="button" @click="setMode('list')" :class="{ 'is-active': mode === 'list' }"
                            :aria-pressed="mode === 'list'" class="sk-mode-btn">
                        <svg class="sk-mode-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10" />
                        </svg>
                        Tampilan Daftar
                    </button>
                    <button type="button" @click="setMode('flow')" :class="{ 'is-active': mode === 'flow' }"
                            :aria-pressed="mode === 'flow'" class="sk-mode-btn">
                        <svg class="sk-mode-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect x="9" y="3" width="6" height="5" rx="1" />
                            <rect x="3" y="16" width="6" height="5" rx="1" />
                            <rect x="15" y="16" width="6" height="5" rx="1" />
                            <path stroke-linecap="round" d="M12 8v4M6 16v-2h12v2" />
                        </svg>
                        Diagram Flow
                    </button>
                </div>
            </div>

            <p x-show="flowError" x-ref="flowError" x-text="flowError" role="alert" style="display: none;"
               class="mb-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"></p>

            <div x-show="mode === 'list'">
                <div class="sk-steps">
                <template x-for="(step, index) in steps" :key="step.uid">
                    <div data-generated
                         :draggable="dragReady === step.uid"
                         @dragstart="dragStart($event, step)"
                         @dragover="if (dragUid !== null) { $event.preventDefault(); overUid = step.uid }"
                         @drop.prevent="drop(index)"
                         @dragend="dragEnd()"
                         :class="{ 'opacity-50': dragUid === step.uid, 'ring-2 ring-[#5B58EB]': overUid === step.uid && dragUid !== step.uid }"
                         class="sk-step flex items-center gap-2.5 rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900/50">

                        <div class="flex shrink-0 items-center gap-1.5">
                            <button type="button" :data-handle="step.uid"
                                    @mousedown="dragReady = step.uid" @mouseup="dragReady = null"
                                    @keydown.up.prevent="moveByKey(index, -1)"
                                    @keydown.down.prevent="moveByKey(index, 1)"
                                    :aria-label="'Pindahkan langkah ' + (index + 1) + ' dengan panah atas atau bawah'"
                                    class="cursor-grab rounded p-0.5 text-slate-400 hover:text-slate-600 focus:outline-none focus:ring-2 focus:ring-[#5B58EB] active:cursor-grabbing dark:hover:text-slate-200">
                                <svg class="h-5 w-5" viewBox="0 0 16 16" fill="currentColor">
                                    <circle cx="5.5" cy="3.5" r="1.3" /><circle cx="10.5" cy="3.5" r="1.3" />
                                    <circle cx="5.5" cy="8" r="1.3" /><circle cx="10.5" cy="8" r="1.3" />
                                    <circle cx="5.5" cy="12.5" r="1.3" /><circle cx="10.5" cy="12.5" r="1.3" />
                                </svg>
                            </button>
                        </div>

                        <div class="sk-row">
                            <div class="sk-action">
                                <select x-model="step.action" @change="changeAction(step, $event.target.value)"
                                        aria-label="Aksi" class="{{ $stepInputClass }}">
                                    @foreach ($actions as $key => $action)
                                        <option value="{{ $key }}">{{ $action['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="min-w-0 flex-1">
                                <template x-if="step.action === 'login'">
                                    <div class="sk-login">
                                        <span class="inline-flex items-center rounded-md bg-[#5B58EB]/10 px-3 py-1 text-xs font-medium text-[#5B58EB] dark:bg-[#56E1E9]/10 dark:text-[#56E1E9]">
                                            Otomatis pakai akun Environment
                                        </span>
                                    </div>
                                </template>

                                <div class="sk-fields" x-show="fieldsOf(step.action).length" :class="{ 'sk-two': fieldsOf(step.action).length > 1 }">
                                    <template x-for="field in fieldsOf(step.action)" :key="step.action + '-' + field.key">
                                        <label class="block min-w-0">
                                            <span class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300" x-text="field.label.split(' (')[0]"></span>
                                            <input :type="field.key === 'seconds' ? 'number' : 'text'"
                                                   :min="field.key === 'seconds' ? 1 : null"
                                                   x-model="step[field.key]" required
                                                   :placeholder="field.label.match(/\((.*)\)/)?.[1] || ''" class="{{ $stepInputClass }}">
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <button type="button" @click="removeStep(index)" :disabled="steps.length === 1" aria-label="Hapus langkah"
                                class="shrink-0 rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30 dark:hover:bg-red-950/40">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 002 2h8a2 2 0 002-2l1-12M9 7V4h6v3" />
                            </svg>
                        </button>
                    </div>
                </template>
            </div>

            <button type="button" @click="addStep()"
                    class="sk-add flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 py-2 text-sm font-medium text-slate-600 hover:border-[#5B58EB] hover:text-[#5B58EB] dark:border-slate-600 dark:text-slate-300">
                <span class="text-lg leading-none" aria-hidden="true">+</span> Tambah Langkah
            </button>
            </div>

            <div x-show="mode === 'flow'" style="display: none;">
                <div class="sk-flow-wrap">
                    <div x-ref="flowCanvas" data-flow-canvas class="sk-flow-canvas"
                         @input="handleFlowInput($event)"
                         @change="handleFlowChange($event)"
                         @click="handleFlowClick($event)"></div>

                    <div class="sk-flow-toolbar">
                        <button type="button" class="sk-flow-tool sk-flow-tool-primary" @click="addFlowStep()">
                            <span aria-hidden="true">+</span> Tambah Langkah
                        </button>
                        <span class="sk-flow-tool-divider" aria-hidden="true"></span>
                        <button type="button" class="sk-flow-tool" @click="zoomFlowIn()" aria-label="Zoom in" title="Zoom in">+</button>
                        <button type="button" class="sk-flow-tool" @click="zoomFlowOut()" aria-label="Zoom out" title="Zoom out">&minus;</button>
                        <button type="button" class="sk-flow-tool" @click="resetFlowZoom()" aria-label="Reset zoom ke 100%" title="Reset zoom ke 100%">100%</button>
                        <button type="button" class="sk-flow-tool" @click="autoLayoutFlow()" title="Rapikan posisi node">
                            Rapikan Posisi
                        </button>
                    </div>
                </div>

                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                    Alur harus satu jalur lurus dari langkah pertama sampai terakhir. Setiap kotak hanya punya satu panah masuk dan satu panah keluar. Geser kanvas dengan dua jari atau seret area kosong.
                    <span x-show="flowReady && !flowError" class="font-semibold text-teal-600 dark:text-teal-400">&check; Alur valid</span>
                </p>
            </div>
        </section>

        {{-- Footer --}}
        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-6 dark:border-slate-800/60">
            <a href="{{ $backUrl ?? route('test-builders.index') }}" class="px-2 text-xs font-semibold text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200">Batal</a>
            <button type="button" @click="preview()" :disabled="previewLoading" class="{{ $secondaryButton }}">Lihat Kode</button>
            <button type="submit" class="inline-flex h-10 items-center rounded-xl bg-gradient-to-r from-[#112C71] to-[#5B58EB] px-5 text-xs font-semibold uppercase tracking-widest text-white shadow-md hover:opacity-95">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
            </button>
        </div>

        {{-- Di akhir form agar tidak menambah jarak atas dari space-y --}}
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif
        <input type="hidden" name="file_name" :value="fullFileName">
        <input type="hidden" name="steps" :value="stepsJson">
        <input type="hidden" name="tags" :value="tags.join(' ')">
    </form>

    {{-- Modal preview (selalu gelap) --}}
    <div x-show="previewOpen" style="display: none;" @keydown.escape.window="previewOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Preview kode">
        <div class="absolute inset-0 bg-slate-950/70" @click="previewOpen = false"></div>

        <div class="relative flex max-h-[85vh] w-full max-w-3xl flex-col rounded-2xl border border-slate-800 bg-slate-950 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-800 px-5 py-3">
                <h3 class="text-sm font-semibold text-slate-100">Preview .spec.ts</h3>
                <button type="button" @click="previewOpen = false" aria-label="Tutup" class="text-xl leading-none text-slate-400 hover:text-white">&times;</button>
            </div>
            <div class="overflow-auto p-5">
                <p x-show="previewLoading" class="text-sm text-slate-400">Membuat kode...</p>
                <p x-show="previewError" x-text="previewError" class="whitespace-pre-line text-sm text-red-400"></p>
                <pre x-show="previewCode" class="text-xs leading-relaxed text-slate-200"><code x-text="previewCode"></code></pre>
            </div>
        </div>
    </div>
</div>
