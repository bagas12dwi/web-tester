window.skenarioBuilder = function (config) {
    let uid = 0;
    let flowEditor = null;
    let flowApplying = false;
    let flowPositions = {};
    let flowPorts = {};
    let flowUidToNode = {};
    let flowNodeToUid = {};
    let flowConnect = null;
    let drawflowLoader = null;

    const FLOW_INPUT = 'input_1';   // titik kiri
    const FLOW_OUTPUT = 'output_1'; // titik kanan

    const DRAWFLOW_JS = 'https://cdn.jsdelivr.net/npm/drawflow@0.0.60/dist/drawflow.min.js';
    const FLOW_STEP_GAP = 230;

    function ensureDrawflow() {
        if (window.Drawflow) return Promise.resolve(window.Drawflow);

        if (drawflowLoader) return drawflowLoader;

        drawflowLoader = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = DRAWFLOW_JS;
            script.async = true;
            script.dataset.drawflowLoader = 'true';
            script.onload = () => window.Drawflow
                ? resolve(window.Drawflow)
                : reject(new Error('Library Drawflow tidak tersedia.'));
            script.onerror = () => reject(new Error('Gagal memuat library Drawflow. Periksa koneksi internet lalu muat ulang halaman.'));
            document.head.appendChild(script);
        }).catch((error) => {
            drawflowLoader = null;
            throw error;
        });

        return drawflowLoader;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[character]));
    }

    function portConnections(ports) {
        return Object.values(ports || {})
            .reduce((all, port) => all.concat(port?.connections || []), []);
    }

    function inputConnections(node) {
        return portConnections(node?.inputs);
    }

    function outputConnections(node) {
        return portConnections(node?.outputs);
    }

    return {
        actions: config.actions,
        name: config.name || '',
        fileName: config.fileName || '',
        tagText: config.tags.join(' '),
        steps: config.steps.map((step) => ({ ...step, uid: ++uid })),

        dragReady: null,
        dragUid: null,
        overUid: null,

        mode: 'list',
        flowReady: false,
        flowError: '',

        previewOpen: false,
        previewLoading: false,
        previewCode: '',
        previewError: '',

        init() {
            const root = this.$root;
            document.addEventListener('turbo:before-cache', () => {
                root.querySelectorAll('[data-generated]').forEach((el) => el.remove());

                const canvas = root.querySelector('[data-flow-canvas]');
                if (canvas) canvas.innerHTML = '';

                flowEditor = null;
                flowPositions = {};
                flowPorts = {};
                flowUidToNode = {};
                flowNodeToUid = {};
                if (flowConnect) {
                    this.detachFlowConnectListeners();
                    flowConnect.svg?.remove();
                    flowConnect = null;
                }
                this.flowReady = false;
            }, { once: true });
        },

        get fullFileName() {
            if (!this.fileName || this.fileName.endsWith('.spec.ts')) return this.fileName;
            return this.fileName + '.spec.ts';
        },

        get stepsJson() {
            return JSON.stringify(this.steps.map(({ uid, ...step }) => step));
        },

        get tagError() {
            return /^\s*(@[^@\s'\\]+\s*)*$/.test(this.tagText)
                ? ''
                : 'Tag tidak valid. Awali setiap tag dengan @, contoh: @smoke @purchasing';
        },

        get tags() {
            return [...new Set(this.tagText.match(/@[^@\s]+/g) || [])];
        },

        fieldsOf(action) {
            return Object.entries(this.actions[action]?.fields || {})
                .map(([key, label]) => ({ key, label }));
        },

        changeAction(step, action) {
            Object.keys(step)
                .filter((key) => key !== 'uid' && key !== 'action')
                .forEach((key) => delete step[key]);
            step.action = action;
            this.fieldsOf(action).forEach((field) => (step[field.key] = ''));
        },

        addStep() {
            const step = { uid: ++uid, action: 'clickButton', text: '' };
            this.steps.push(step);
        },

        removeStep(index) {
            if (this.steps.length > 1) this.steps.splice(index, 1);
        },

        move(from, to) {
            if (from < 0 || to < 0 || to >= this.steps.length || from === to) return;
            const [step] = this.steps.splice(from, 1);
            this.steps.splice(to, 0, step);
        },

        moveByKey(index, offset) {
            const id = this.steps[index].uid;
            this.move(index, index + offset);
            this.$nextTick(() => this.$root.querySelector(`[data-handle="${id}"]`)?.focus());
        },

        dragStart(event, step) {
            this.dragUid = step.uid;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(step.uid));
        },

        drop(index) {
            this.move(this.steps.findIndex((s) => s.uid === this.dragUid), index);
            this.dragEnd();
        },

        dragEnd() {
            this.dragReady = this.dragUid = this.overUid = null;
        },

        handleSubmit(event) {
            if (this.mode === 'flow' && !this.commitFlowOrder()) {
                event.preventDefault();
                this.$nextTick(() => this.$refs.flowError?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                return;
            }

            const input = event.target.querySelector('input[name="steps"]');
            if (input) input.value = this.stepsJson;
        },

        async preview() {
            if (this.mode === 'flow' && !this.commitFlowOrder()) {
                this.previewOpen = true;
                this.previewLoading = false;
                this.previewCode = '';
                this.previewError = this.flowError || 'Alur diagram belum valid.';
                return;
            }

            this.previewOpen = true;
            this.previewLoading = true;
            this.previewCode = '';
            this.previewError = '';

            if (this.tagError) {
                this.previewError = this.tagError;
                this.previewLoading = false;
                return;
            }

            try {
                const response = await fetch(config.previewUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                    },
                    body: JSON.stringify({
                        name: this.name,
                        file_name: this.fullFileName,
                        tags: this.tags.join(' '),
                        steps: this.stepsJson,
                    }),
                });

                const data = await response.json();

                if (!response.ok) {
                    this.previewError = data.errors
                        ? Object.values(data.errors).flat().join('\n')
                        : (data.message || 'Gagal membuat kode.');
                    return;
                }

                this.previewCode = data.code;
            } catch (error) {
                this.previewError = 'Tidak bisa menghubungi server. Muat ulang halaman lalu coba lagi.';
            } finally {
                this.previewLoading = false;
            }
        },

        /* ------------------------------------------------------------------ *
         * Diagram Flow (Drawflow)
         * ------------------------------------------------------------------ */

        async setMode(mode) {
            if (mode === this.mode) return;

            if (mode === 'list') {
                // Tetap izinkan pindah mode meski alur belum valid. Pesan error
                // dibiarkan terlihat di atas daftar agar pengguna bisa memperbaikinya.
                if (flowEditor) this.commitFlowOrder();

                this.mode = 'list';
                if (!flowEditor) this.flowError = '';
                return;
            }

            this.mode = 'flow';
            this.flowError = '';

            await this.$nextTick();

            if (!await this.initFlow()) {
                this.mode = 'list';
                return;
            }

            this.renderFlow(false);
        },

        async initFlow() {
            if (flowEditor) return true;

            try {
                await ensureDrawflow();
            } catch (error) {
                this.flowError = error.message;
                return false;
            }

            await this.$nextTick();

            const container = this.$refs.flowCanvas;
            if (!container) {
                this.flowError = 'Kanvas diagram belum siap. Muat ulang halaman lalu coba lagi.';
                return false;
            }

            // Drawflow dapat meninggalkan DOM lama saat halaman dipulihkan Turbo.
            // Selalu buat elemen kanvas baru agar listener lama ikut terbuang.
            container.innerHTML = '';

            const surface = document.createElement('div');
            surface.className = 'sk-flow-surface';
            container.appendChild(surface);

            flowEditor = new window.Drawflow(surface);
            flowEditor.reroute = true;
            flowEditor.editor_mode = 'edit';
            flowEditor.start();

            flowEditor.on('connectionCreated', (connection) => this.onFlowConnectionCreated(connection));
            flowEditor.on('connectionRemoved', () => {
                if (!flowApplying) this.refreshFlowValidation();
            });
            flowEditor.on('nodeMoved', (id) => this.captureFlowNodePosition(id));
            flowEditor.on('nodeRemoved', (id) => this.onFlowNodeRemoved(id));

            // Trackpad dua jari mengirim event wheel. Pakai untuk menggeser
            // kanvas, bukan menggulir halaman. Pinch (ctrlKey) tetap di-zoom.
            surface.addEventListener('wheel', (event) => this.handleFlowWheel(event), { passive: false });

            // Tarik garis alur manual dari titik kanan node ke titik kiri node lain.
            // Listener capture + stopPropagation agar Drawflow tidak ikut menggeser node.
            container.addEventListener('pointerdown', (event) => this.beginFlowConnect(event), true);
            container.addEventListener('mousedown', (event) => this.blockFlowConnectMouse(event), true);
            container.addEventListener('touchstart', (event) => this.blockFlowConnectTouch(event), true);

            this.flowReady = true;

            return true;
        },

        renderFlow(preserveGraphOrder = false, preservePositions = false) {
            if (!flowEditor) return;

            if (preserveGraphOrder) this.commitFlowOrder();

            if (!preservePositions) this.captureFlowPositions();

            const liveUids = new Set(this.steps.map((step) => step.uid));
            Object.keys(flowPositions).forEach((stepUid) => {
                if (!liveUids.has(Number(stepUid))) delete flowPositions[stepUid];
            });
            Object.keys(flowPorts).forEach((stepUid) => {
                if (!liveUids.has(Number(stepUid))) delete flowPorts[stepUid];
            });

            // Posisi default: kiri-ke-kanan, lalu turun ke baris berikutnya jika tidak cukup ruang.
            const nodeWidth = 336;
            const gapX = 120;
            const gapY = 90;
            const startX = 60;
            const startY = 92;
            const canvasWidth = this.$refs.flowCanvas?.clientWidth || 1200;
            const available = Math.max(nodeWidth, canvasWidth - startX - 40);
            const cols = Math.max(1, Math.floor((available + gapX) / (nodeWidth + gapX)));

            const data = {};
            const nodeIds = [];

            this.steps.forEach((step, index) => {
                const nodeId = String(index + 1);

                // Node baru diletakkan tepat di kanan node sebelumnya.
                // Jika tidak muat, turun ke baris berikutnya (tidak menumpuk).
                let defaultPos;
                const prevPos = index > 0 ? flowPositions[this.steps[index - 1].uid] : null;

                if (prevPos) {
                    const candidateX = (Number(prevPos.x) || 0) + nodeWidth + gapX;
                    defaultPos = candidateX + nodeWidth <= canvasWidth - 40
                        ? { x: candidateX, y: Number(prevPos.y) || startY }
                        : { x: startX, y: (Number(prevPos.y) || startY) + FLOW_STEP_GAP + gapY };
                } else {
                    const col = index % cols;
                    const row = Math.floor(index / cols);
                    defaultPos = {
                        x: startX + col * (nodeWidth + gapX),
                        y: startY + row * (FLOW_STEP_GAP + gapY),
                    };
                }

                const position = flowPositions[step.uid] || defaultPos;

                if (!flowPositions[step.uid]) {
                    flowPositions[step.uid] = position;
                }

                nodeIds.push(nodeId);

                data[nodeId] = {
                    id: nodeId,
                    name: 'step',
                    data: { uid: step.uid },
                    class: 'sk-flow-df-node',
                    html: this.flowNodeHtml(step, index),
                    typenode: false,
                    // Hanya port kiri (masuk) dan kanan (keluar) yang dibuat.
                    // Drawflow memberi nama class output berdasarkan urutan (output_1),
                    // jadi key data wajib output_1 agar path koneksi bisa dihitung.
                    inputs: {
                        [FLOW_INPUT]: { connections: [] },
                    },
                    outputs: {
                        [FLOW_OUTPUT]: { connections: [] },
                    },
                    pos_x: position.x,
                    pos_y: position.y,
                };
            });

            for (let index = 0; index < nodeIds.length - 1; index++) {
                const outputClass = FLOW_OUTPUT;
                const inputClass = FLOW_INPUT;

                data[nodeIds[index]].outputs[outputClass].connections.push({
                    node: nodeIds[index + 1],
                    output: inputClass,
                });
                data[nodeIds[index + 1]].inputs[inputClass].connections.push({
                    node: nodeIds[index],
                    input: outputClass,
                });
            }

            flowApplying = true;
            flowEditor.import({ drawflow: { Home: { data } } });
            flowApplying = false;

            this.rebuildFlowMaps();

            // Pastikan port kiri/kanan bisa ditarik tanpa menyeret node.
            this.$refs.flowCanvas
                ?.querySelectorAll('.drawflow-node .input, .drawflow-node .output')
                .forEach((el) => {
                    el.classList.add('nodrag');
                    el.style.pointerEvents = 'auto';
                });

            this.refreshFlowValidation();
        },

        flowNodeHtml(step, index) {
            const fields = this.fieldsOf(step.action);

            const options = Object.entries(this.actions)
                .map(([key, item]) => `<option value="${escapeHtml(key)}"${key === step.action ? ' selected' : ''}>${escapeHtml(item.label)}</option>`)
                .join('');

            let body = '<p class="sk-flow-empty">Tidak perlu isian tambahan.</p>';

            if (step.action === 'login') {
                body = '<div class="sk-flow-login"><span class="sk-flow-badge">Otomatis pakai akun Environment</span></div>';
            } else if (fields.length) {
                body = `<div class="sk-flow-fields${fields.length > 1 ? ' sk-flow-two' : ''}">${
                    fields.map((field) => {
                        const label = field.label.split(' (')[0];
                        const placeholder = field.label.match(/\((.*)\)/)?.[1] || '';
                        const type = field.key === 'seconds' ? 'number' : 'text';
                        const min = field.key === 'seconds' ? ' min="1"' : '';

                        return `<label class="sk-flow-field">
                            <span>${escapeHtml(label)}</span>
                            <input type="${type}"${min} required data-flow-field="${escapeHtml(field.key)}"
                                   value="${escapeHtml(step[field.key] ?? '')}"
                                   placeholder="${escapeHtml(placeholder)}"
                                   class="sk-flow-input"
                                   onpointerdown="event.stopPropagation()" onmousedown="event.stopPropagation()"
                                   onkeydown="event.stopPropagation()">
                        </label>`;
                    }).join('')
                }</div>`;
            }

            return `<div class="sk-flow-node" data-flow-node data-flow-uid="${step.uid}">
                <div class="sk-flow-head">
                    <span class="sk-flow-number" data-flow-number>#${index + 1}</span>
                    <select data-flow-action class="sk-flow-select" aria-label="Aksi langkah ${index + 1}"
                            onpointerdown="event.stopPropagation()" onmousedown="event.stopPropagation()"
                            onkeydown="event.stopPropagation()">
                        ${options}
                    </select>
                    <button type="button" data-flow-delete class="sk-flow-delete" aria-label="Hapus langkah ${index + 1}"
                            title="Hapus langkah"
                            onpointerdown="event.stopPropagation()" onmousedown="event.stopPropagation()"
                            onkeydown="event.stopPropagation()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 002 2h8a2 2 0 002-2l1-12M9 7V4h6v3" />
                        </svg>
                    </button>
                </div>
                <div class="sk-flow-body">${body}</div>
            </div>`;
        },

        rebuildFlowMaps() {
            flowUidToNode = {};
            flowNodeToUid = {};

            const nodes = flowEditor?.drawflow?.drawflow?.[flowEditor.module]?.data || {};

            Object.entries(nodes).forEach(([id, node]) => {
                const stepUid = node?.data?.uid;
                if (stepUid === undefined || stepUid === null) return;

                flowNodeToUid[id] = stepUid;
                flowUidToNode[stepUid] = id;
            });
        },

        captureFlowPositions() {
            const nodes = flowEditor?.drawflow?.drawflow?.[flowEditor.module]?.data || {};

            Object.entries(nodes).forEach(([id, node]) => {
                const stepUid = flowNodeToUid[id] ?? node?.data?.uid;
                if (stepUid === undefined || stepUid === null) return;

                flowPositions[stepUid] = {
                    x: Number(node.pos_x) || 0,
                    y: Number(node.pos_y) || 0,
                };
            });
        },

        captureFlowNodePosition(id) {
            const key = String(id);
            const node = flowEditor?.getNodeFromId(key);
            if (!node) return;

            const stepUid = flowNodeToUid[key] ?? node?.data?.uid;
            if (stepUid === undefined || stepUid === null) return;

            flowPositions[stepUid] = {
                x: Number(node.pos_x) || 0,
                y: Number(node.pos_y) || 0,
            };
        },

        readFlowOrder() {
            const nodes = flowEditor?.drawflow?.drawflow?.[flowEditor.module]?.data || {};
            const ids = Object.keys(nodes);

            if (!ids.length) {
                return { order: [], error: 'Kanvas masih kosong. Tambahkan minimal satu langkah.' };
            }

            for (const id of ids) {
                if (inputConnections(nodes[id]).length > 1) {
                    return { order: [], error: 'Satu langkah hanya boleh memiliki satu panah masuk. Hapus koneksi ganda lalu coba lagi.' };
                }

                if (outputConnections(nodes[id]).length > 1) {
                    return { order: [], error: 'Satu langkah hanya boleh memiliki satu panah keluar.' };
                }
            }

            const starts = ids.filter((id) => inputConnections(nodes[id]).length === 0);

            if (!starts.length) {
                return { order: [], error: 'Alur membentuk lingkaran (loop). Susun langkah menjadi satu jalur lurus tanpa kembali ke langkah sebelumnya.' };
            }

            if (starts.length > 1) {
                return { order: [], error: 'Ada lebih dari satu langkah awal. Sambungkan semua kotak menjadi satu alur lurus dari atas ke bawah.' };
            }

            const order = [];
            const visited = new Set();
            let current = starts[0];

            while (current !== undefined && current !== null) {
                if (visited.has(current)) {
                    return { order: [], error: 'Alur membentuk lingkaran (loop). Periksa kembali panah antar langkah.' };
                }

                visited.add(current);

                const node = nodes[current];
                if (!node) break;

                const stepUid = node?.data?.uid;
                if (stepUid === undefined || stepUid === null) {
                    return { order: [], error: 'Ada kotak langkah yang datanya tidak lengkap. Hapus lalu buat ulang langkah tersebut.' };
                }

                order.push(stepUid);

                const outputs = outputConnections(node);
                if (!outputs.length) break;

                current = String(outputs[0].node);
            }

            if (order.length !== ids.length) {
                return { order, error: 'Ada langkah yang tidak tersambung ke alur utama. Tarik panah dari langkah sebelumnya ke langkah tersebut, atau hapus langkah yang terpisah.' };
            }

            return { order, error: '' };
        },

        refreshFlowValidation() {
            const result = this.readFlowOrder();
            this.flowError = result.error;
            this.applyFlowNumbers(result.error ? [] : result.order);
            return result;
        },

        applyFlowNumbers(order) {
            const positions = new Map();
            order.forEach((stepUid, index) => positions.set(String(stepUid), index + 1));

            const container = this.$refs.flowCanvas;
            if (!container) return;

            container.querySelectorAll('.drawflow-node').forEach((element) => {
                const id = element.id.replace(/^node-/, '');
                const stepUid = flowNodeToUid[id];
                const number = element.querySelector('[data-flow-number]');
                if (!number) return;

                number.textContent = stepUid !== undefined && positions.has(String(stepUid))
                    ? `#${positions.get(String(stepUid))}`
                    : '#—';
            });
        },

        commitFlowOrder() {
            if (!flowEditor) return true;

            const result = this.readFlowOrder();

            if (result.error) {
                this.flowError = result.error;
                this.applyFlowNumbers([]);
                return false;
            }

            const remaining = new Map(this.steps.map((step) => [step.uid, step]));
            const ordered = [];

            for (const stepUid of result.order) {
                const step = remaining.get(stepUid);

                if (!step) {
                    this.flowError = 'Data langkah tidak sinkron dengan diagram. Muat ulang halaman lalu coba lagi.';
                    return false;
                }

                ordered.push(step);
                remaining.delete(stepUid);
            }

            if (remaining.size) {
                this.flowError = 'Ada langkah yang tidak tersambung ke alur utama.';
                return false;
            }

            this.steps = ordered;
            this.flowError = '';
            this.applyFlowNumbers(result.order);

            return true;
        },

        /* ------------------------------------------------------------------ *
         * Tarik & sambung garis alur manual (kanan -> kiri)
         * ------------------------------------------------------------------ */

        blockFlowConnectMouse(event) {
            if (!event.target.closest?.('.output')) return;
            event.preventDefault();
            event.stopPropagation();
        },

        blockFlowConnectTouch(event) {
            if (!event.target.closest?.('.output')) return;
            event.stopPropagation();
        },

        beginFlowConnect(event) {
            if (!flowEditor || (event.pointerType === 'mouse' && event.button !== 0)) return;

            const output = event.target.closest?.('.output');
            const node = output?.closest('.drawflow-node');
            if (!output || !node) return;

            // Jangan biarkan Drawflow menggeser node / memulai koneksi bawaannya.
            event.preventDefault();
            event.stopPropagation();

            if (flowConnect) this.cancelFlowConnect();

            const wrap = node.closest('.sk-flow-wrap') || this.$refs.flowCanvas;
            if (!wrap) return;

            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.classList.add('sk-flow-preview');
            svg.setAttribute('aria-hidden', 'true');
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.classList.add('sk-flow-preview-path');
            svg.appendChild(path);
            wrap.appendChild(svg);

            const start = this.flowPortCenter(output, wrap);

            flowConnect = {
                sourceId: node.id.replace(/^node-/, ''),
                wrap,
                svg,
                path,
                start,
                pointerId: event.pointerId,
                target: null,
            };

            this.drawFlowPreview(start, this.flowPointerPoint(event, wrap));
            this.attachFlowConnectListeners();
        },

        attachFlowConnectListeners() {
            this._flowConnectMove = (event) => this.moveFlowConnect(event);
            this._flowConnectEnd = (event) => this.endFlowConnect(event);
            this._flowConnectCancel = () => this.cancelFlowConnect();

            window.addEventListener('pointermove', this._flowConnectMove, true);
            window.addEventListener('pointerup', this._flowConnectEnd, true);
            window.addEventListener('pointercancel', this._flowConnectCancel, true);
        },

        detachFlowConnectListeners() {
            if (this._flowConnectMove) window.removeEventListener('pointermove', this._flowConnectMove, true);
            if (this._flowConnectEnd) window.removeEventListener('pointerup', this._flowConnectEnd, true);
            if (this._flowConnectCancel) window.removeEventListener('pointercancel', this._flowConnectCancel, true);

            this._flowConnectMove = null;
            this._flowConnectEnd = null;
            this._flowConnectCancel = null;
        },

        flowPointerPoint(event, wrap) {
            const rect = wrap.getBoundingClientRect();
            return { x: event.clientX - rect.left, y: event.clientY - rect.top };
        },

        flowPortCenter(element, wrap) {
            const rect = element.getBoundingClientRect();
            const wrapRect = wrap.getBoundingClientRect();
            return {
                x: rect.left + rect.width / 2 - wrapRect.left,
                y: rect.top + rect.height / 2 - wrapRect.top,
            };
        },

        drawFlowPreview(start, end) {
            if (!flowConnect) return;

            const dx = Math.max(48, Math.abs(end.x - start.x) / 2);
            const path = `M ${start.x} ${start.y} C ${start.x + dx} ${start.y}, ${end.x - dx} ${end.y}, ${end.x} ${end.y}`;
            flowConnect.path.setAttribute('d', path);
        },

        setFlowConnectTarget(node) {
            if (!flowConnect) return;

            if (flowConnect.target === node) return;

            flowConnect.target?.classList.remove('is-connect-target');
            flowConnect.target = node;
            node?.classList.add('is-connect-target');
        },

        moveFlowConnect(event) {
            if (!flowConnect) return;

            event.preventDefault();
            this.drawFlowPreview(flowConnect.start, this.flowPointerPoint(event, flowConnect.wrap));

            const hit = document.elementFromPoint(event.clientX, event.clientY);
            const input = hit?.closest?.('.input');
            const node = input?.closest('.drawflow-node') || null;
            const id = node ? node.id.replace(/^node-/, '') : null;

            this.setFlowConnectTarget(id && id !== flowConnect.sourceId ? node : null);
        },

        endFlowConnect(event) {
            if (!flowConnect) return;

            event.preventDefault();

            const sourceId = flowConnect.sourceId;
            const hit = document.elementFromPoint(event.clientX, event.clientY);
            const input = hit?.closest?.('.input');
            const targetNode = input?.closest('.drawflow-node') || null;
            const targetId = targetNode ? targetNode.id.replace(/^node-/, '') : null;

            this.cancelFlowConnect();

            if (!targetId || targetId === sourceId || !flowEditor) return;

            // Aturan 1 panah keluar: hapus koneksi keluar lama dari node sumber.
            const sourceNode = flowEditor.getNodeFromId(sourceId);
            Object.entries(sourceNode?.outputs || {}).forEach(([port, data]) => {
                (data?.connections || []).forEach((item) => {
                    flowApplying = true;
                    flowEditor.removeSingleConnection(sourceId, String(item.node), port, item.input);
                    flowApplying = false;
                });
            });

            flowEditor.addConnection(sourceId, targetId, FLOW_OUTPUT, FLOW_INPUT);
            this.refreshFlowValidation();
        },

        cancelFlowConnect() {
            if (!flowConnect) return;

            this.detachFlowConnectListeners();
            flowConnect.target?.classList.remove('is-connect-target');
            flowConnect.svg?.remove();
            flowConnect = null;
        },

        onFlowConnectionCreated(connection) {
            if (flowApplying) return;

            const outputClass = connection.output_class || FLOW_OUTPUT;
            const inputClass = connection.input_class || FLOW_INPUT;
            const from = String(connection.output_id);
            const to = String(connection.input_id);

            if (from === to) {
                flowApplying = true;
                flowEditor.removeSingleConnection(from, to, outputClass, inputClass);
                flowApplying = false;
                this.flowError = 'Langkah tidak boleh terhubung ke dirinya sendiri.';
                this.applyFlowNumbers([]);
                return;
            }

            const fromNode = flowEditor.getNodeFromId(from);
            const toNode = flowEditor.getNodeFromId(to);

            // Kumpulkan koneksi lama di semua port, kecuali koneksi yang baru dibuat.
            const extraOutputs = [];
            Object.entries(fromNode?.outputs || {}).forEach(([portClass, port]) => {
                (port?.connections || []).forEach((item) => {
                    const isNew = portClass === outputClass
                        && String(item.node) === to
                        && item.output === inputClass;

                    if (!isNew) {
                        extraOutputs.push({
                            node: String(item.node),
                            outputClass: portClass,
                            inputClass: item.output,
                        });
                    }
                });
            });

            const extraInputs = [];
            Object.entries(toNode?.inputs || {}).forEach(([portClass, port]) => {
                (port?.connections || []).forEach((item) => {
                    const isNew = portClass === inputClass
                        && String(item.node) === from
                        && item.input === outputClass;

                    if (!isNew) {
                        extraInputs.push({
                            node: String(item.node),
                            outputClass: item.input,
                            inputClass: portClass,
                        });
                    }
                });
            });

            if (extraOutputs.length || extraInputs.length) {
                // Satu langkah hanya boleh punya satu panah masuk dan satu panah
                // keluar, dari port mana pun, agar alur tetap linear.
                flowApplying = true;

                extraOutputs.forEach((extra) => {
                    flowEditor.removeSingleConnection(from, extra.node, extra.outputClass, extra.inputClass);
                });

                extraInputs.forEach((extra) => {
                    flowEditor.removeSingleConnection(extra.node, to, extra.outputClass, extra.inputClass);
                });

                flowApplying = false;
            }

            const fromUid = flowNodeToUid[from] ?? fromNode?.data?.uid;
            const toUid = flowNodeToUid[to] ?? toNode?.data?.uid;

            if (fromUid !== undefined && fromUid !== null) {
                flowPorts[fromUid] = { ...(flowPorts[fromUid] || {}), output: outputClass };
            }

            if (toUid !== undefined && toUid !== null) {
                flowPorts[toUid] = { ...(flowPorts[toUid] || {}), input: inputClass };
            }

            this.refreshFlowValidation();
        },

        onFlowNodeRemoved(id) {
            if (flowApplying) return;

            const key = String(id);
            const stepUid = flowNodeToUid[key];

            delete flowNodeToUid[key];
            if (stepUid !== undefined) delete flowUidToNode[stepUid];

            if (stepUid === undefined) return;

            const index = this.steps.findIndex((step) => step.uid === stepUid);
            if (index === -1) return;

            if (this.steps.length <= 1) {
                this.flowError = 'Minimal satu langkah harus tetap ada di skenario.';
                this.$nextTick(() => this.renderFlow(false));
                return;
            }

            this.steps.splice(index, 1);
            delete flowPositions[stepUid];
            delete flowPorts[stepUid];
            this.flowError = '';

            this.$nextTick(() => this.renderFlow());
        },

        handleFlowInput(event) {
            const input = event.target.closest?.('[data-flow-field]');
            if (!input) return;

            const host = input.closest('[data-flow-node]');
            if (!host) return;

            const step = this.steps.find((item) => String(item.uid) === String(host.dataset.flowUid));
            if (!step) return;

            step[input.dataset.flowField] = input.value;
        },

        handleFlowChange(event) {
            const action = event.target.closest?.('[data-flow-action]');

            if (action) {
                const host = action.closest('[data-flow-node]');
                const step = host
                    ? this.steps.find((item) => String(item.uid) === String(host.dataset.flowUid))
                    : null;

                if (!step || step.action === action.value) return;

                this.changeAction(step, action.value);
                this.renderFlow(true);
                return;
            }

            this.handleFlowInput(event);
        },

        handleFlowClick(event) {
            const button = event.target.closest?.('[data-flow-delete]');
            if (!button) return;

            const host = button.closest('[data-flow-node]');
            if (!host) return;

            const stepUid = Number(host.dataset.flowUid);
            const index = this.steps.findIndex((step) => step.uid === stepUid);
            if (index === -1) return;

            if (this.steps.length <= 1) {
                this.flowError = 'Minimal satu langkah harus tetap ada di skenario.';
                return;
            }

            this.commitFlowOrder();
            const targetIndex = this.steps.findIndex((step) => step.uid === stepUid);
            if (targetIndex === -1) return;

            this.steps.splice(targetIndex, 1);
            delete flowPositions[stepUid];
            delete flowPorts[stepUid];
            this.flowError = '';
            this.renderFlow(false);
        },

        addFlowStep() {
            this.commitFlowOrder();

            const step = { uid: ++uid, action: 'clickButton', text: '' };
            this.steps.push(step);
            this.flowError = '';

            // renderFlow menyambungkan node baru ke node terakhir secara otomatis.
            this.renderFlow(false);
        },

        autoLayoutFlow() {
            if (!flowEditor) return;

            const result = this.readFlowOrder();
            const order = result.error ? this.steps.map((step) => step.uid) : result.order;

            // Jika alur valid, sinkronkan urutan steps agar render ulang konsisten.
            if (!result.error) {
                const byUid = new Map(this.steps.map((step) => [step.uid, step]));
                const ordered = order.map((id) => byUid.get(id)).filter(Boolean);
                if (ordered.length === this.steps.length) {
                    this.steps = ordered;
                }
            }

            // Susun kiri-ke-kanan, lalu turun ke baris berikutnya jika ruang horizontal habis.
            const nodeWidth = 336; // lebar node (.drawflow-node = 21rem)
            const gapX = 120;
            const gapY = 90;
            const startX = 60;
            const startY = 92;
            const canvasWidth = this.$refs.flowCanvas?.clientWidth || 1200;
            const available = Math.max(nodeWidth, canvasWidth - startX - 40);
            const cols = Math.max(1, Math.floor((available + gapX) / (nodeWidth + gapX)));

            const positionByUid = new Map();
            order.forEach((stepUid, index) => {
                const col = index % cols;
                const row = Math.floor(index / cols);
                positionByUid.set(stepUid, {
                    col,
                    row,
                    x: startX + col * (nodeWidth + gapX),
                    y: startY + row * (FLOW_STEP_GAP + gapY),
                });
            });

            // Hanya ada port kiri (masuk) dan kanan (keluar).
            order.forEach((stepUid) => {
                const pos = positionByUid.get(stepUid);
                if (!pos) return;
                flowPositions[stepUid] = { x: pos.x, y: pos.y };
                flowPorts[stepUid] = { input: FLOW_INPUT, output: FLOW_OUTPUT };
            });

            // Render ulang agar koneksi memakai port yang sesuai tata letak.
            this.renderFlow(false, true);
            flowEditor.zoom_reset();
        },

        handleFlowWheel(event) {
            if (!flowEditor || event.ctrlKey) return;

            const multiplier = event.deltaMode === 1
                ? 16
                : event.deltaMode === 2
                    ? (flowEditor.container?.clientHeight || 1)
                    : 1;

            event.preventDefault();

            flowEditor.canvas_x -= event.deltaX * multiplier;
            flowEditor.canvas_y -= event.deltaY * multiplier;
            flowEditor.precanvas.style.transform = `translate(${flowEditor.canvas_x}px, ${flowEditor.canvas_y}px) scale(${flowEditor.zoom})`;
        },

        zoomFlowIn() {
            flowEditor?.zoom_in();
        },
        zoomFlowOut() {
            flowEditor?.zoom_out();
        },

        resetFlowZoom() {
            flowEditor?.zoom_reset();
        },
    };
};
