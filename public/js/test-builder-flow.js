/*
 * Tampilan diagram alur untuk Pembuat Skenario (tahap lanjutan).
 * Memakai Drawflow (dimuat dari CDN oleh halaman). File ini TIDAK mengubah format data:
 * hasil akhirnya tetap array steps yang sama dengan tampilan daftar:
 *   [{ action: 'login' }, { action: 'goto', url: '/x' }, ...]
 * SpecGenerator tidak perlu tahu apakah langkah dibuat dari daftar atau dari diagram.
 */
(function (root) {
    'use strict';

    var SLOT_IN = 'input_1';
    var SLOT_OUT = 'output_1';
    var START_X = 140;
    var START_Y = 40;
    var COLS = 1;          // satu kolom: alur vertikal dari atas ke bawah
    var STRIDE_X = 320;
    var STRIDE_Y = 200;

    /** Posisi kotak ke-i (mulai 0): ke bawah (COLS = 1), atau kiri ke kanan lalu baris berikutnya. */
    function slot(i) {
        return { x: START_X + (i % COLS) * STRIDE_X, y: START_Y + Math.floor(i / COLS) * STRIDE_Y };
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function findDef(actions, key) {
        for (var i = 0; i < actions.length; i++) {
            if (actions[i].key === key) return actions[i];
        }
        return null;
    }

    /** Isi kotak: judul aksi + kolom isian. Atribut df-<kolom> mengikat input ke data kotak. */
    function nodeHtml(def) {
        var fields = def.fields.map(function (f) {
            return '<label class="tb-field"><span>' + esc(f.label) + '</span>' +
                '<input type="text" df-' + f.key + ' placeholder="' + esc(f.placeholder) + '"></label>';
        }).join('');

        return '<div class="tb-node">' +
            '<div class="tb-title"><span class="tb-no">-</span><span class="tb-name">' + esc(def.label) + '</span><small>' + esc(def.group) + '</small></div>' +
            (fields || '<div class="tb-note">Tidak perlu isian</div>') +
            '</div>';
    }

    /** Kelas kotak: warna garis atas mengikuti kelompok aksi (tb-g-dasar, tb-g-erp). */
    function groupClass(def) {
        return 'tb-step tb-g-' + String(def.group || 'dasar').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function connectionsOf(node, kind, slot) {
        var bag = node[kind] && node[kind][slot];
        return (bag && bag.connections) || [];
    }

    /**
     * Hasil export Drawflow -> daftar langkah urut mengikuti panah.
     * Syarat: satu jalur lurus. Satu kotak awal, tiap kotak maksimal satu panah masuk/keluar,
     * semua kotak ikut dalam jalur, tidak ada lingkaran.
     * Return { steps } atau { error }.
     */
    function flowToSteps(exported, actions) {
        var data = (((exported || {}).drawflow || {}).Home || {}).data || {};
        var ids = Object.keys(data);

        if (ids.length === 0) return { error: 'Tambahkan minimal satu kotak.' };

        var starts = ids.filter(function (id) {
            return connectionsOf(data[id], 'inputs', SLOT_IN).length === 0;
        });

        if (starts.length === 0) return { error: 'Jalur membentuk lingkaran. Harus ada satu kotak awal.' };
        if (starts.length > 1) {
            return { error: 'Ada ' + starts.length + ' kotak awal. Sambungkan semua kotak menjadi satu jalur.' };
        }

        var order = [];
        var seen = {};
        var current = starts[0];

        while (current !== undefined) {
            if (seen[current]) return { error: 'Jalur membentuk lingkaran.' };
            seen[current] = true;
            order.push(current);

            var outs = connectionsOf(data[current], 'outputs', SLOT_OUT);
            if (outs.length > 1) return { error: 'Satu kotak hanya boleh punya satu panah keluar (tidak ada percabangan).' };
            current = outs.length ? String(outs[0].node) : undefined;
        }

        if (order.length !== ids.length) {
            return { error: 'Ada kotak yang belum tersambung ke jalur. Sambungkan semua kotak.' };
        }

        var steps = [];
        for (var i = 0; i < order.length; i++) {
            var node = data[order[i]];
            var key = node.data && node.data.action;
            var def = findDef(actions, key);

            if (!def) return { error: 'Kotak ' + (i + 1) + ': aksi tidak dikenal.' };

            var step = { action: key };
            def.fields.forEach(function (f) {
                var v = node.data[f.key];
                step[f.key] = v == null ? '' : String(v);
            });
            steps.push(step);
        }

        return { steps: steps };
    }

    /** Daftar langkah -> struktur import Drawflow (tersambung berurutan). */
    function stepsToExport(steps, actions) {
        var data = {};
        var n = steps.length;

        steps.forEach(function (step, i) {
            var def = findDef(actions, step.action);
            if (!def) return;
            var id = i + 1;
            var nodeData = { action: def.key };
            def.fields.forEach(function (f) { nodeData[f.key] = step[f.key] == null ? '' : String(step[f.key]); });

            data[String(id)] = {
                id: id,
                name: def.key,
                data: nodeData,
                class: groupClass(def),
                html: nodeHtml(def),
                typenode: false,
                inputs: { input_1: { connections: id > 1 ? [{ node: String(id - 1), input: SLOT_OUT }] : [] } },
                outputs: { output_1: { connections: id < n ? [{ node: String(id + 1), output: SLOT_IN }] : [] } },
                pos_x: slot(i).x,
                pos_y: slot(i).y
            };
        });

        return { drawflow: { Home: { data: data } } };
    }

    /** Tambah satu kotak di slot berikutnya. Disambung ke ujung jalur kalau ujungnya tunggal. */
    function appendNode(exported, def) {
        var data = (exported.drawflow.Home.data = exported.drawflow.Home.data || {});
        var ids = Object.keys(data);
        var newId = ids.reduce(function (m, id) { return Math.max(m, parseInt(id, 10)); }, 0) + 1;
        var at = slot(ids.length);

        var tails = ids.filter(function (id) {
            return connectionsOf(data[id], 'outputs', SLOT_OUT).length === 0;
        });

        var nodeData = { action: def.key };
        def.fields.forEach(function (f) { nodeData[f.key] = ''; });

        var node = {
            id: newId, name: def.key, data: nodeData, class: groupClass(def), html: nodeHtml(def), typenode: false,
            inputs: { input_1: { connections: [] } },
            outputs: { output_1: { connections: [] } },
            pos_x: at.x, pos_y: at.y
        };

        if (tails.length === 1) {
            var tail = data[tails[0]];
            tail.outputs.output_1.connections.push({ node: String(newId), output: SLOT_IN });
            node.inputs.input_1.connections.push({ node: String(tails[0]), input: SLOT_OUT });
        }

        data[String(newId)] = node;
        return exported;
    }


    /** Urutan kotak (id) mengikuti panah. Kosong bila belum tepat satu kotak awal. */
    function orderIds(exported) {
        var data = (((exported || {}).drawflow || {}).Home || {}).data || {};
        var ids = Object.keys(data);
        var starts = ids.filter(function (id) { return connectionsOf(data[id], 'inputs', SLOT_IN).length === 0; });
        if (starts.length !== 1) return [];

        var order = [];
        var seen = {};
        var current = starts[0];
        while (current !== undefined && !seen[current]) {
            seen[current] = true;
            order.push(current);
            var outs = connectionsOf(data[current], 'outputs', SLOT_OUT);
            current = outs.length === 1 ? String(outs[0].node) : undefined;
        }
        return order;
    }

    /** Kepala panah: satu definisi marker SVG untuk seluruh halaman. */
    function ensureMarker(doc) {
        if (doc.getElementById('tb-arrow-defs')) return;
        var NS = 'http://www.w3.org/2000/svg';
        var svg = doc.createElementNS(NS, 'svg');
        svg.setAttribute('id', 'tb-arrow-defs');
        svg.setAttribute('width', '0');
        svg.setAttribute('height', '0');
        svg.setAttribute('style', 'position:absolute');
        var marker = doc.createElementNS(NS, 'marker');
        marker.setAttribute('id', 'tb-arrow');
        marker.setAttribute('viewBox', '0 0 10 10');
        marker.setAttribute('refX', '16');
        marker.setAttribute('refY', '5');
        marker.setAttribute('markerWidth', '14');
        marker.setAttribute('markerHeight', '14');
        marker.setAttribute('markerUnits', 'userSpaceOnUse');
        marker.setAttribute('orient', 'auto');
        var path = doc.createElementNS(NS, 'path');
        path.setAttribute('d', 'M1 1 L9 5 L1 9 Z');
        path.setAttribute('fill', '#5B58EB');
        marker.appendChild(path);
        svg.appendChild(marker);
        doc.body.appendChild(svg);
    }

    /** Pasang editor Drawflow di container. */
    function create(container, actions, notify) {
        var editor = new root.Drawflow(container);
        editor.reroute = false;
        editor.start();

        notify = notify || function () {};
        ensureMarker(container.ownerDocument);

        // Garis keluar dari bawah kotak dan masuk dari atas kotak berikutnya (bukan kiri-kanan).
        editor.createCurvature = function (sx, sy, ex, ey, curvature) {
            var dy = Math.max(Math.abs(ey - sy) * curvature, 40);
            return ' M ' + sx + ' ' + sy + ' C ' + sx + ' ' + (sy + dy) + ' ' + ex + ' ' + (ey - dy) + ' ' + ex + ' ' + ey;
        };

        function decorate() {
            var paths = container.querySelectorAll('.connection .main-path');
            for (var i = 0; i < paths.length; i++) {
                if (!paths[i].getAttribute('marker-end')) paths[i].setAttribute('marker-end', 'url(#tb-arrow)');
            }
        }

        // Nomor urutan di tiap kotak: mengikuti panah. "-" bila belum masuk jalur.
        function renumber() {
            var order = orderIds(editor.export());
            var badges = container.querySelectorAll('.tb-no');
            for (var i = 0; i < badges.length; i++) badges[i].textContent = '-';
            order.forEach(function (id, idx) {
                var badge = container.querySelector('#node-' + id + ' .tb-no');
                if (badge) badge.textContent = String(idx + 1);
            });
        }

        function refresh() { decorate(); renumber(); }

        // Panah baru dibuat Drawflow tiap user menarik garis: beri kepala panah juga.
        var queued = false;
        new root.MutationObserver(function () {
            if (queued) return;
            queued = true;
            (root.requestAnimationFrame || root.setTimeout)(function () { queued = false; decorate(); });
        }).observe(container, { childList: true, subtree: true });

        // Jaga bentuk jalur lurus saat user menarik panah.
        editor.on('connectionCreated', function (c) {
            var out = editor.getNodeFromId(c.output_id);
            var inn = editor.getNodeFromId(c.input_id);
            var message = '';

            if (String(c.output_id) === String(c.input_id)) {
                message = 'Kotak tidak boleh tersambung ke dirinya sendiri.';
            } else if (connectionsOf(out, 'outputs', c.output_class).length > 1) {
                message = 'Satu kotak hanya boleh punya satu panah keluar.';
            } else if (connectionsOf(inn, 'inputs', c.input_class).length > 1) {
                message = 'Satu kotak hanya boleh punya satu panah masuk.';
            }

            if (message) {
                editor.removeSingleConnection(c.output_id, c.input_id, c.output_class, c.input_class);
                notify(message);
            }
            refresh();
        });
        editor.on('connectionRemoved', refresh);
        editor.on('nodeRemoved', refresh);

        return {
            load: function (steps) {
                editor.clear();
                editor.import(stepsToExport(steps, actions));
                refresh();
            },
            add: function (key) {
                var def = findDef(actions, key);
                if (!def) return;
                var next = appendNode(editor.export(), def);
                editor.clear();
                editor.import(next);
                refresh();
            },
            toSteps: function () {
                return flowToSteps(editor.export(), actions);
            },
            editor: editor
        };
    }

    root.TestBuilderFlow = {
        create: create,
        flowToSteps: flowToSteps,
        stepsToExport: stepsToExport,
        appendNode: appendNode,
        nodeHtml: nodeHtml,
        orderIds: orderIds
    };
})(typeof window !== 'undefined' ? window : globalThis);