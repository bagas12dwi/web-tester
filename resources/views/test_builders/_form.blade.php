@php
    $oldSteps = old('steps') ? json_decode(old('steps'), true) : null;
    $initialSteps = is_array($oldSteps) ? $oldSteps : ($builder->steps ?? []);
    $inputClass = 'block w-full rounded-xl border-slate-200 bg-slate-50 shadow-sm focus:border-[#5B58EB] focus:ring-[#5B58EB] dark:bg-slate-900/60 dark:border-slate-700 dark:text-white transition-colors text-sm';
    $iconBtn = 'p-1.5 rounded-lg text-slate-500 hover:text-[#5B58EB] hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 disabled:opacity-30 disabled:hover:bg-transparent transition-colors';
@endphp

<div class="py-8">
    <div class="mx-auto max-w-5xl sm:px-6 lg:px-8">
        <div
            class="bg-white shadow-xl dark:bg-[#0A1930] sm:rounded-2xl border border-slate-100 dark:border-slate-800/60 p-8">

            <form action="{{ $formAction }}" method="POST" data-turbo="false" @submit="onSubmit($event)" x-data="{
                      actions: @js($actions),
                      name: @js(old('name', $builder->name ?? '')),
                      tags: @js(old('tags', $builder->tags ?? '')),
                      steps: @js($initialSteps).map((s, n) => ({ ...s, _id: n + 1 })),
                      nextId: {{ count($initialSteps) + 1 }},
                      code: '',
                      error: '',
                      loading: false,
                      view: 'flow',
                      flowLoading: true,
                      flowError: '',
                      flowPick: '',

                      get groups() {
                          const out = [];
                          this.actions.forEach(a => {
                              let g = out.find(x => x.name === a.group);
                              if (!g) { g = { name: a.group, items: [] }; out.push(g); }
                              g.items.push(a);
                          });
                          return out;
                      },
                      def(key) { return this.actions.find(a => a.key === key); },
                      fieldsOf(step) { const d = this.def(step.action); return d ? d.fields : []; },
                      blank(key) {
                          const s = { _id: this.nextId++, action: key };
                          this.def(key).fields.forEach(f => { s[f.key] = ''; });
                          return s;
                      },
                      add() { this.steps.push(this.blank(this.actions[0].key)); },
                      setAction(i, key) { this.steps.splice(i, 1, this.blank(key)); },
                      remove(i) { this.steps.splice(i, 1); },
                      move(i, dir) {
                          const j = i + dir;
                          if (j < 0 || j >= this.steps.length) return;
                          const s = this.steps.splice(i, 1)[0];
                          this.steps.splice(j, 0, s);
                      },
                      payloadList() { return this.steps.map(({ _id, ...rest }) => rest); },
                      payload() { return JSON.stringify(this.payloadList()); },
                      canPreview() { return this.view === 'flow' || this.steps.length > 0; },

                      // ---- Tampilan diagram (Drawflow, dimuat saat dibutuhkan) ----
                      loadFlowAssets() {
                          const css = (href) => {
                              if ([...document.querySelectorAll('link[rel=stylesheet]')].some(l => l.href === href)) return Promise.resolve();
                              return new Promise((ok) => {
                                  const l = document.createElement('link');
                                  l.rel = 'stylesheet'; l.href = href; l.onload = l.onerror = () => ok();
                                  document.head.appendChild(l);
                              });
                          };
                          const js = (src, ready) => {
                              if (ready()) return Promise.resolve();
                              return new Promise((ok, fail) => {
                                  const s = document.createElement('script');
                                  s.src = src; s.onload = () => ok(); s.onerror = () => fail(new Error(src));
                                  document.head.appendChild(s);
                              });
                          };
                          return Promise.all([
                              css('https://cdn.jsdelivr.net/npm/drawflow@0.0.60/dist/drawflow.min.css'),
                              css('{{ asset('css/test-builder-flow.css') }}'),
                              js('https://cdn.jsdelivr.net/npm/drawflow@0.0.60/dist/drawflow.min.js', () => window.Drawflow)
                          ]).then(() => js('{{ asset('js/test-builder-flow.js') }}', () => window.TestBuilderFlow));
                      },
                      async init() { await this.openFlow(); },
                      // Buka diagram: muat Drawflow lalu gambar langkah sebagai kotak. Gagal -> kembali ke daftar.
                      async openFlow() {
                          this.flowError = '';
                          this.flowLoading = true;
                          try {
                              await this.loadFlowAssets();
                          } catch (e) {
                              this.view = 'list';
                              this.flowLoading = false;
                              this.flowError = 'Diagram tidak bisa dimuat (cek koneksi internet). Tampilan daftar tetap bisa dipakai.';
                              return;
                          }
                          this.view = 'flow';
                          await this.$nextTick();
                          const el = this.$refs.flow;
                          if (!el._tb) {
                              el._tb = window.TestBuilderFlow.create(el, this.actions, (m) => { this.flowError = m; });
                          }
                          el._tb.load(this.payloadList());
                          this.flowLoading = false;
                      },
                      showFlow() {
                          if (this.view === 'flow') return;
                          this.openFlow();
                      },
                      showList() {
                          if (this.view === 'list') return;
                          if (!this.syncFlow()) return;
                          this.view = 'list';
                      },
                      flowAdd() {
                          this.flowError = '';
                          if (this.$refs.flow._tb) this.$refs.flow._tb.add(this.flowPick || this.actions[0].key);
                      },
                      // Diagram -> steps (urut mengikuti panah). false = jalur belum valid.
                      syncFlow() {
                          const flow = this.$refs.flow && this.$refs.flow._tb;
                          if (this.view !== 'flow' || !flow) return true;
                          const r = flow.toSteps();
                          if (r.error) { this.flowError = r.error; return false; }
                          this.steps = r.steps.map(s => ({ ...s, _id: this.nextId++ }));
                          this.flowError = '';
                          return true;
                      },
                      onSubmit(e) {
                          if (!this.syncFlow()) { e.preventDefault(); this.error = this.flowError; return; }
                          this.$refs.stepsInput.value = this.payload();
                      },

                      async preview() {
                          if (!this.syncFlow()) { this.error = this.flowError; this.code = ''; return; }
                          this.loading = true; this.error = ''; this.code = '';
                          try {
                              const res = await fetch('{{ route('testbuilders.preview') }}', {
                                  method: 'POST',
                                  headers: {
                                      'Content-Type': 'application/json',
                                      'Accept': 'application/json',
                                      'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                                  },
                                  body: JSON.stringify({ name: this.name, tags: this.tags, steps: this.payload() })
                              });
                              const data = await res.json();
                              if (res.ok) {
                                  this.code = data.code;
                              } else {
                                  this.error = Object.values(data.errors || {}).flat()[0] || data.message || 'Gagal membuat kode.';
                              }
                          } catch (e) {
                              this.error = 'Tidak bisa menghubungi server.';
                          }
                          this.loading = false;
                      }
                  }">
                @csrf
                @if ($method !== 'POST')
                    @method($method)
                @endif

                @if (isset($errors) && $errors->any())
                    <div
                        class="mb-6 p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 shadow-sm">
                        <h3 class="font-bold text-sm text-rose-800 dark:text-rose-200 mb-2">Gagal menyimpan skenario</h3>
                        <ul class="list-disc list-inside text-xs text-rose-600 dark:text-rose-300 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="space-y-6">

                    <!-- Nama + Tag -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="name"
                                class="block text-sm font-bold text-slate-700 dark:text-slate-200 mb-1">Nama skenario
                                <span class="text-rose-500">*</span></label>
                            <input type="text" id="name" name="name" x-model="name" required
                                placeholder="Buat Order Pembelian" class="{{ $inputClass }}">
                        </div>
                        <div>
                            <label for="tags"
                                class="block text-sm font-bold text-slate-700 dark:text-slate-200 mb-1">Tag</label>
                            <input type="text" id="tags" name="tags" x-model="tags" placeholder="@purchasing @smoke"
                                class="{{ $inputClass }} font-mono">
                        </div>
                    </div>

                    <!-- Langkah -->
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <span class="block text-sm font-bold text-slate-700 dark:text-slate-200">Langkah <span
                                    class="text-rose-500">*</span></span>
                            <div
                                class="inline-flex rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden text-xs font-semibold">
                                <button type="button" @click="showFlow()"
                                    :class="view === 'flow' ? 'bg-[#5B58EB] text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
                                    class="px-3 py-1.5 transition-colors">Diagram</button>
                                <button type="button" @click="showList()"
                                    :class="view === 'list' ? 'bg-[#5B58EB] text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
                                    class="px-3 py-1.5 transition-colors">Daftar</button>
                            </div>
                        </div>
                        <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Test berjalan mengikuti panah
                            (diagram) atau dari atas ke bawah (daftar). Isian boleh memakai <code
                                class="font-mono text-[#5B58EB] dark:text-[#56E1E9]">{waktu}</code> (diganti
                            Date.now()). Daftar dan diagram menghasilkan kode yang sama.</p>

                        <p x-show="flowError && view === 'list'" x-text="flowError"
                            class="mb-3 p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-700 dark:text-rose-300"
                            style="display: none;"></p>

                        <!-- Tampilan daftar -->
                        <div x-show="view === 'list'" style="display: none;">
                            <p x-show="steps.length === 0"
                                class="py-6 text-center text-sm text-slate-500 dark:text-slate-400 border border-dashed border-slate-300 dark:border-slate-700 rounded-xl"
                                style="display: none;">
                                Belum ada langkah. Klik "Tambah langkah".
                            </p>

                            <div class="space-y-3">
                                <template x-for="(step, i) in steps" :key="step._id">
                                    <div
                                        class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-900/40">
                                        <span
                                            class="mt-2 w-6 shrink-0 text-center text-sm font-bold text-slate-500 dark:text-slate-400"
                                            x-text="i + 1"></span>

                                        <div class="flex-1 grid grid-cols-1 md:grid-cols-3 gap-3">
                                            <label class="block">
                                                <span
                                                    class="block mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</span>
                                                <select class="{{ $inputClass }}"
                                                    @change="setAction(i, $event.target.value)">
                                                    <template x-for="g in groups" :key="g.name">
                                                        <optgroup :label="g.name">
                                                            <template x-for="a in g.items" :key="a.key">
                                                                <option :value="a.key" :selected="a.key === step.action"
                                                                    x-text="a.label"></option>
                                                            </template>
                                                        </optgroup>
                                                    </template>
                                                </select>
                                            </label>

                                            <template x-for="f in fieldsOf(step)" :key="f.key">
                                                <label class="block">
                                                    <span
                                                        class="block mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                                                        x-text="f.label"></span>
                                                    <input type="text" class="{{ $inputClass }}"
                                                        :placeholder="f.placeholder" x-model="steps[i][f.key]">
                                                </label>
                                            </template>

                                            <p x-show="fieldsOf(step).length === 0"
                                                class="self-end pb-2 text-xs text-slate-500 dark:text-slate-400 md:col-span-2"
                                                style="display: none;">
                                                Tidak perlu isian<span x-show="step.action === 'login'"
                                                    style="display: none;"> (memakai akun Environment)</span>.
                                            </p>
                                        </div>

                                        <div class="flex items-center shrink-0">
                                            <button type="button" @click="move(i, -1)" :disabled="i === 0"
                                                class="{{ $iconBtn }}" title="Naik">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M5 15l7-7 7 7"></path>
                                                </svg>
                                            </button>
                                            <button type="button" @click="move(i, 1)" :disabled="i === steps.length - 1"
                                                class="{{ $iconBtn }}" title="Turun">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                                </svg>
                                            </button>
                                            <button type="button" @click="remove(i)"
                                                class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors"
                                                title="Hapus langkah">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                    </path>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <button type="button" @click="add()"
                                class="mt-3 inline-flex items-center px-3 py-2 text-xs font-semibold text-[#5B58EB] dark:text-[#56E1E9] bg-[#5B58EB]/10 hover:bg-[#5B58EB]/20 rounded-lg transition-colors">
                                + Tambah langkah
                            </button>

                        </div>

                        <!-- Tampilan diagram -->
                        <div x-show="view === 'flow'">
                            <div class="flex flex-wrap items-center gap-2 mb-3">
                                <select x-model="flowPick" class="{{ $inputClass }} !w-auto">
                                    <template x-for="g in groups" :key="g.name">
                                        <optgroup :label="g.name">
                                            <template x-for="a in g.items" :key="a.key">
                                                <option :value="a.key" x-text="a.label"></option>
                                            </template>
                                        </optgroup>
                                    </template>
                                </select>
                                <button type="button" @click="flowAdd()"
                                    class="inline-flex items-center px-3 py-2 text-xs font-semibold text-[#5B58EB] dark:text-[#56E1E9] bg-[#5B58EB]/10 hover:bg-[#5B58EB]/20 rounded-lg transition-colors">+
                                    Tambah kotak</button>
                                <span class="text-xs text-slate-500 dark:text-slate-400">Tarik dari titik kanan satu
                                    kotak ke titik kiri kotak berikutnya. Klik kotak lalu tekan Delete untuk
                                    menghapus.</span>
                            </div>
                            <p x-show="flowError" x-text="flowError"
                                class="mb-3 p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-700 dark:text-rose-300"
                                style="display: none;"></p>
                            <p x-show="flowLoading" class="mb-3 text-xs text-slate-500 dark:text-slate-400">Memuat
                                diagram...</p>
                            <div id="tb-flow" x-ref="flow"></div>
                        </div>

                        <input type="hidden" name="steps" x-ref="stepsInput" :value="payload()">
                    </div>

                    <!-- Pratinjau kode -->
                    <div x-show="code || error" style="display: none;">
                        <p x-show="error"
                            class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-700 dark:text-rose-300"
                            x-text="error" style="display: none;"></p>
                        <div x-show="code"
                            class="rounded-2xl border border-slate-700/80 overflow-hidden shadow-lg bg-slate-950"
                            style="display: none;">
                            <div
                                class="px-4 py-2.5 bg-slate-900 border-b border-slate-800 text-xs font-mono text-slate-400">
                                Kode yang akan dihasilkan (hanya pratinjau, belum disimpan)</div>
                            <pre
                                class="p-4 overflow-x-auto text-sm leading-relaxed text-slate-100 font-mono"><code x-text="code"></code></pre>
                        </div>
                    </div>
                </div>

                <!-- Tombol aksi -->
                <div
                    class="mt-8 pt-6 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between">
                    <button type="button" @click="preview()" :disabled="loading || !canPreview()"
                        class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-50 transition-colors">
                        <span x-text="loading ? 'Memuat...' : 'Lihat kode'"></span>
                    </button>
                    <div class="flex items-center space-x-3">
                        <a href="{{ route('testbuilders.index') }}" data-turbo="true"
                            class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">Batal</a>
                        <button type="submit"
                            class="inline-flex items-center px-6 py-2.5 bg-gradient-to-r from-[#112C71] to-[#5B58EB] hover:opacity-95 text-white text-sm font-semibold rounded-xl shadow-md shadow-[#5B58EB]/30 transition-all">Simpan</button>
                    </div>
                </div>

            </form>
        </div>
    </div>
</div>