/* KSS Seat Map Editor — SVG drag-and-drop seat positioning */
(function ($) {
    'use strict';

    if (typeof KSS_EditorData === 'undefined') {
        initBlockingEditor();
        return;
    }

    // ── Constants ──────────────────────────────────────────────────────────
    const GRID   = 25;
    const SEAT_R = 10;
    let   gridStep = GRID; // toggled by ½ button

    const SECTION_COLORS = {
        'PRÍZEMIE':         '#4caf50',
        'NULTÝ RAD':        '#ff9800',
        'PRÍSTAVKY':        '#9c27b0',
        'BALKÓN STRED':     '#2196f3',
        'BALKÓN ĽAVÝ BOK':  '#00bcd4',
        'BALKÓN PRAVÝ BOK': '#03a9f4',
        'PARKET':           '#f44336',
    };

    // ── State ──────────────────────────────────────────────────────────────
    let seats     = (KSS_EditorData.seats || []).map(s => Object.assign({}, s, { id: +s.id }));
    let elements  = (KSS_EditorData.elements || []).map((e, i) => Object.assign({}, e, { eid: e.eid ?? -(i + 1) }));
    let selected  = new Set();   // seat ids
    let selElem   = null;        // selected element eid
    let undoStack = [];
    let redoStack = [];
    let tool      = 'select';
    let dragSeat  = null;
    let dragElem  = null;
    let dragOffX  = 0, dragOffY = 0;
    let scale     = 1;
    let panX      = 0, panY = 0;
    let selRect   = null;
    let selStart  = null;
    let nextTmpId = -1;
    let nextEid   = -(elements.length + 1);

    const svg      = document.getElementById('kss-seat-canvas');
    const layer    = document.getElementById('kss-seats-layer');
    const elLayer  = document.getElementById('kss-elements-layer');
    const selLayer = document.getElementById('kss-selection-rect-layer');

    renderAll();
    updateSections();
    updateCount();

    // ── Toolbar ────────────────────────────────────────────────────────────
    $('#kss-tool-add').on('click', function () {
        tool = tool === 'add' ? 'select' : 'add';
        $(this).toggleClass('button-primary', tool === 'add');
        $('#kss-tool-add-element').removeClass('button-primary');
        svg.style.cursor = tool === 'add' ? 'crosshair' : 'default';
    });

    $('#kss-tool-add-element').on('click', function () {
        tool = tool === 'add-element' ? 'select' : 'add-element';
        $(this).toggleClass('button-primary', tool === 'add-element');
        $('#kss-tool-add').removeClass('button-primary');
        svg.style.cursor = tool === 'add-element' ? 'crosshair' : 'default';
    });

    $('#kss-grid-half').on('click', function () {
        gridStep = (gridStep === GRID) ? GRID / 2 : GRID;
        $(this).toggleClass('button-primary', gridStep < GRID);
    });

    $('#kss-tool-duplicate').on('click', duplicateSelected);
    $('#kss-tool-delete').on('click', deleteSelected);
    $('#kss-undo').on('click', undo);
    $('#kss-redo').on('click', redo);
    $('#kss-zoom-in').on('click',  () => { scale = Math.min(scale + 0.2, 4); applyTransform(); });
    $('#kss-zoom-out').on('click', () => { scale = Math.max(scale - 0.2, 0.3); applyTransform(); });
    $('#kss-zoom-fit').on('click', fitToCanvas);

    // ── SVG canvas mouse events ────────────────────────────────────────────
    svg.addEventListener('mousedown', function (e) {
        const pt = svgPoint(e);

        if (tool === 'add') {
            const gx = Math.round(pt.x / gridStep) * gridStep;
            const gy = Math.round(pt.y / gridStep) * gridStep;
            addSeat(gx, gy);
            return;
        }

        if (tool === 'add-element') {
            const gx = Math.round(pt.x / gridStep) * gridStep;
            const gy = Math.round(pt.y / gridStep) * gridStep;
            addElement(gx, gy);
            return;
        }

        if (e.target === svg || e.target.tagName === 'rect' || e.target.tagName === 'path') {
            if (!e.shiftKey) { selected.clear(); selElem = null; hideElemPanel(); }
            selStart = pt;
            selRect  = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            selRect.setAttribute('fill', 'rgba(33,150,243,0.15)');
            selRect.setAttribute('stroke', '#2196f3');
            selRect.setAttribute('stroke-width', '1');
            selLayer.appendChild(selRect);
        }
    });

    svg.addEventListener('mousemove', function (e) {
        if (dragElem !== null) {
            const pt  = svgPoint(e);
            const el  = elements.find(el => el.eid === dragElem);
            if (el) {
                el.x = Math.round((pt.x - dragOffX) / GRID) * GRID;
                el.y = Math.round((pt.y - dragOffY) / GRID) * GRID;
                renderElements();
            }
            return;
        }

        if (dragSeat !== null) {
            const pt = svgPoint(e);
            const dx = pt.x - dragOffX;
            const dy = pt.y - dragOffY;
            const gx = Math.round(dx / gridStep) * gridStep;
            const gy = Math.round(dy / gridStep) * gridStep;

            const primary = seats.find(s => s.id === dragSeat);
            if (!primary) return;
            const offX = gx - primary.x_pos;
            const offY = gy - primary.y_pos;
            if (offX === 0 && offY === 0) return; // no grid change yet, skip render

            // Move all selected seats by the same delta to preserve relative positions.
            selected.forEach(id => {
                if (id === dragSeat) return; // primary handled below for precision
                const s = seats.find(s => s.id === id);
                if (s) { s.x_pos += offX; s.y_pos += offY; }
            });
            primary.x_pos = gx; // set primary to exact snapped value
            primary.y_pos = gy;
            renderAll();
            return;
        }

        if (!selStart) return;
        const pt = svgPoint(e);
        const x  = Math.min(pt.x, selStart.x);
        const y  = Math.min(pt.y, selStart.y);
        const w  = Math.abs(pt.x - selStart.x);
        const h  = Math.abs(pt.y - selStart.y);
        selRect.setAttribute('x', x);
        selRect.setAttribute('y', y);
        selRect.setAttribute('width', w);
        selRect.setAttribute('height', h);
    });

    svg.addEventListener('mouseup', function (e) {
        if (dragElem !== null) {
            snapshot();
            dragElem = null;
            return;
        }

        if (dragSeat !== null) {
            snapshot();
            dragSeat = null;
            return;
        }

        if (!selStart) return;
        const pt  = svgPoint(e);
        const rx1 = Math.min(pt.x, selStart.x);
        const ry1 = Math.min(pt.y, selStart.y);
        const rx2 = rx1 + Math.abs(pt.x - selStart.x);
        const ry2 = ry1 + Math.abs(pt.y - selStart.y);

        seats.forEach(s => {
            if (+s.x_pos >= rx1 && +s.x_pos <= rx2 && +s.y_pos >= ry1 && +s.y_pos <= ry2) {
                selected.add(s.id);
            }
        });
        renderAll();
        if (selRect) selLayer.removeChild(selRect);
        selRect  = null;
        selStart = null;
        showProps();
    });

    // ── Render ─────────────────────────────────────────────────────────────
    function renderAll() {
        renderElements();
        layer.innerHTML = '';
        seats.forEach(renderSeat);
    }

    function renderElements() {
        elLayer.innerHTML = '';
        elements.forEach(function (el) {
            const isSel = el.eid === selElem;
            const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            g.setAttribute('transform', `translate(${el.x},${el.y})`);
            g.setAttribute('data-eid', el.eid);
            g.style.cursor = 'move';

            const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            rect.setAttribute('width',  el.width);
            rect.setAttribute('height', el.height);
            rect.setAttribute('rx',     el.radius ?? 4);
            rect.setAttribute('fill',   el.fill ?? '#37474f');
            rect.setAttribute('stroke', isSel ? '#ff9800' : 'transparent');
            rect.setAttribute('stroke-width', isSel ? 2 : 0);
            g.appendChild(rect);

            if (el.text) {
                const txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                txt.setAttribute('x',                  el.width / 2);
                txt.setAttribute('y',                  el.height / 2);
                txt.setAttribute('text-anchor',        'middle');
                txt.setAttribute('dominant-baseline',  'central');
                txt.setAttribute('font-size',          el.fontSize ?? 11);
                txt.setAttribute('font-family',        'Arial, sans-serif');
                txt.setAttribute('font-weight',        'bold');
                txt.setAttribute('letter-spacing',     '1');
                txt.setAttribute('fill',               el.textColor ?? '#ffffff');
                txt.setAttribute('pointer-events',     'none');
                txt.textContent = el.text;
                g.appendChild(txt);
            }

            g.addEventListener('mousedown', function (e) {
                e.stopPropagation();
                selElem = el.eid;
                selected.clear();
                renderAll();
                showElemPanel(el);
                const pt = svgPoint(e);
                dragElem = el.eid;
                dragOffX = pt.x - el.x;
                dragOffY = pt.y - el.y;
            });

            elLayer.appendChild(g);
        });
    }

    function renderSeat(s) {
        const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('transform', `translate(${s.x_pos},${s.y_pos}) rotate(${s.rotation || 0})`);
        g.setAttribute('data-id', s.id);
        g.style.cursor = 'pointer';

        const color = SECTION_COLORS[s.section] || '#90a4ae';
        const isSel = selected.has(+s.id);

        const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('r',            SEAT_R);
        circle.setAttribute('fill',         isSel ? '#ff9800' : color);
        circle.setAttribute('stroke',       isSel ? '#e65100' : 'rgba(255,255,255,0.6)');
        circle.setAttribute('stroke-width', isSel ? 2 : 1);
        g.appendChild(circle);

        const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        text.setAttribute('text-anchor',       'middle');
        text.setAttribute('dominant-baseline', 'central');
        text.setAttribute('font-size',         '7');
        text.setAttribute('fill',              '#fff');
        text.setAttribute('pointer-events',    'none');
        text.textContent = s.seat_label || s.seat_number;
        g.appendChild(text);

        g.addEventListener('mousedown', function (e) {
            e.stopPropagation();
            const id = +this.getAttribute('data-id');

            let selChanged = false;
            if (e.shiftKey) {
                if (selected.has(id)) selected.delete(id); else selected.add(id);
                selChanged = true;
            } else if (!selected.has(id)) {
                selected = new Set([id]);
                selChanged = true;
            }
            // Only re-render when selection actually changes (not on drag-start of already-selected seat).
            if (selChanged) { renderAll(); showProps(); }

            dragSeat = id;
            const seat = seats.find(s => s.id === id);
            const pt   = svgPoint(e);
            dragOffX   = pt.x - seat.x_pos;
            dragOffY   = pt.y - seat.y_pos;
        });

        layer.appendChild(g);
    }

    // ── Add element ────────────────────────────────────────────────────────
    function addElement(x, y) {
        snapshot();
        const el = {
            eid:       nextEid--,
            x:         x,
            y:         y,
            width:     100,
            height:    40,
            text:      'Prvok',
            fill:      '#37474f',
            textColor: '#ffffff',
            fontSize:  11,
            radius:    4,
        };
        elements.push(el);
        selElem = el.eid;
        selected.clear();
        renderAll();
        showElemPanel(el);
    }

    function showElemPanel(el) {
        $('#elem-text').val(el.text || '');
        $('#elem-width').val(el.width || 100);
        $('#elem-height').val(el.height || 40);
        $('#elem-fill').val(el.fill || '#37474f');
        $('#elem-text-color').val(el.textColor || '#ffffff');
        $('#elem-font-size').val(el.fontSize || 11);
        $('#elem-radius').val(el.radius ?? 4);
        $('#kss-elem-panel').show();
        $('#kss-props-panel').hide();
    }

    function hideElemPanel() {
        $('#kss-elem-panel').hide();
    }

    $('#kss-apply-elem').on('click', function () {
        const el = elements.find(el => el.eid === selElem);
        if (!el) return;
        snapshot();
        el.text      = $('#elem-text').val();
        el.width     = +$('#elem-width').val() || 100;
        el.height    = +$('#elem-height').val() || 40;
        el.fill      = $('#elem-fill').val();
        el.textColor = $('#elem-text-color').val();
        el.fontSize  = +$('#elem-font-size').val() || 11;
        el.radius    = +$('#elem-radius').val() ?? 4;
        renderAll();
    });

    $('#kss-elem-close').on('click', function () {
        selElem = null;
        hideElemPanel();
        renderAll();
    });

    // ── Add seat ───────────────────────────────────────────────────────────
    function addSeat(x, y) {
        snapshot();
        const seat = {
            id:             nextTmpId--,
            hall_id:        KSS_EditorData.hall_id,
            section:        'PRÍZEMIE',
            row_order:      1,
            row_label:      'I.',
            seat_number:    1,
            seat_side:      'P',
            seat_label:     '1',
            x_pos:          x,
            y_pos:          y,
            level:          'ground',
            entrance:       'Hlavný vchod',
            price_tier:     1,
            visible_online: 1,
            rotation:       0,
        };
        seats.push(seat);
        selected = new Set([seat.id]);
        renderAll();
        updateSections();
        updateCount();
        showProps();
    }

    // ── Properties panel ───────────────────────────────────────────────────
    function showProps() {
        if (selected.size === 0) { $('#kss-props-panel').hide(); return; }
        const selSeats = seats.filter(s => selected.has(+s.id));
        if (!selSeats.length) return;

        $('#kss-props-panel').show();

        // Returns common value when all selected seats share it, else null (mixed).
        function common(fn) {
            const vals = selSeats.map(fn);
            return vals.every(v => String(v) === String(vals[0])) ? vals[0] : null;
        }
        function setField(sel, fn) {
            const v = common(fn);
            $(sel).val(v === null ? '' : v);
        }

        // Section
        const section  = common(s => s.section);
        const $secSel  = $('#prop-section');
        const knownSec = $secSel.find('option').map((_, o) => o.value).get();
        if (section === null) {
            $secSel.val('');
            $('#prop-section-custom').hide();
        } else if (knownSec.includes(section)) {
            $secSel.val(section);
            $('#prop-section-custom').hide();
        } else {
            $secSel.val('');
            $('#prop-section-custom').show().val(section);
        }

        setField('#prop-row-label',   s => s.row_label);
        setField('#prop-row-order',   s => s.row_order);
        setField('#prop-seat-number', s => s.seat_number);
        setField('#prop-seat-side',   s => s.seat_side);
        setField('#prop-seat-label',  s => s.seat_label);
        setField('#prop-level',       s => s.level);
        setField('#prop-entrance',    s => s.entrance);
        setField('#prop-price-tier',  s => s.price_tier);
        setField('#prop-rotation',    s => s.rotation || 0);

        // Checkbox: indeterminate when mixed
        const vis = common(s => +s.visible_online);
        const $cb  = $('#prop-visible-online');
        if (vis === null) {
            $cb.prop('indeterminate', true).prop('checked', false);
        } else {
            $cb.prop('indeterminate', false).prop('checked', vis === 1);
        }
    }

    // Clear indeterminate as soon as user clicks the checkbox.
    $('#prop-visible-online').on('change', function () {
        $(this).prop('indeterminate', false);
    });

    $('#prop-section').on('change', function () {
        $('#prop-section-custom').toggle(this.value === '');
    });

    $('#kss-apply-props').on('click', function () {
        snapshot();

        const sectionSel    = $('#prop-section').val();
        const sectionCustom = $('#prop-section-custom').val().trim();
        const sectionFinal  = sectionSel || sectionCustom || null;

        const rowLabel  = $('#prop-row-label').val();
        const rowOrder  = $('#prop-row-order').val();
        const seatNum   = $('#prop-seat-number').val();
        const seatSide  = $('#prop-seat-side').val();
        const seatLabel = $('#prop-seat-label').val();
        const level     = $('#prop-level').val();
        const entrance  = $('#prop-entrance').val();
        const priceTier = $('#prop-price-tier').val();
        const rotation  = $('#prop-rotation').val();
        const $cb       = $('#prop-visible-online');
        const visIndet  = $cb.prop('indeterminate');

        selected.forEach(id => {
            const s = seats.find(s => s.id === id);
            if (!s) return;
            // Only overwrite a field when it has a value (non-empty = user set it).
            if (sectionFinal)     s.section        = sectionFinal;
            if (rowLabel  !== '') s.row_label      = rowLabel;
            if (rowOrder  !== '') s.row_order      = +rowOrder;
            if (seatNum   !== '') s.seat_number    = +seatNum;
            if (seatSide  !== '') s.seat_side      = seatSide;
            if (seatLabel !== '') s.seat_label     = seatLabel;
            if (level     !== '') s.level          = level;
            if (entrance  !== '') s.entrance       = entrance;
            if (priceTier !== '') s.price_tier     = +priceTier;
            if (rotation  !== '') s.rotation       = +rotation;
            if (!visIndet)        s.visible_online = $cb.is(':checked') ? 1 : 0;
        });
        renderAll();
        updateSections();
    });

    $('#kss-props-close').on('click', function () {
        selected.clear();
        renderAll();
        $('#kss-props-panel').hide();
    });

    // ── Sections panel ─────────────────────────────────────────────────────
    function updateSections() {
        const counts = {};
        seats.forEach(s => { counts[s.section] = (counts[s.section] || 0) + 1; });
        const html = Object.entries(counts).map(([name, cnt]) => {
            const color = SECTION_COLORS[name] || '#90a4ae';
            return `<div class="kss-section-item" data-section="${name}" style="border-left:4px solid ${color}">
                        <strong>${name}</strong> <span>${cnt}</span>
                    </div>`;
        }).join('');
        $('#kss-sections-list').html(html || '<p style="color:#888">Žiadne sekcie.</p>');

        $('.kss-section-item').on('click', function () {
            const section = $(this).data('section');
            selected = new Set(seats.filter(s => s.section === section).map(s => s.id));
            renderAll();
            showProps();
        });
    }

    function updateCount() {
        $('#kss-seat-count').text(seats.length + ' miest');
    }

    // ── Duplicate ──────────────────────────────────────────────────────────
    function duplicateSelected() {
        if (!selected.size) return;
        snapshot();

        const offset  = GRID * 2; // place copies 2 grid steps below/right of originals
        const newIds  = new Set();

        selected.forEach(id => {
            const src = seats.find(s => s.id === id);
            if (!src) return;
            const copy = Object.assign({}, src, {
                id:    nextTmpId--,
                x_pos: src.x_pos + offset,
                y_pos: src.y_pos + offset,
            });
            seats.push(copy);
            newIds.add(copy.id);
        });

        // Select only the new copies so they can be immediately repositioned.
        selected = newIds;
        renderAll();
        updateSections();
        updateCount();
        showProps();
    }

    // ── Delete ─────────────────────────────────────────────────────────────
    function deleteSelected() {
        if (!selected.size && selElem === null) return;
        if (!confirm(KSS_Editor.i18n.confirm_delete)) return;
        snapshot();
        if (selElem !== null) {
            elements = elements.filter(el => el.eid !== selElem);
            selElem  = null;
            hideElemPanel();
        }
        if (selected.size) {
            seats = seats.filter(s => !selected.has(+s.id));
            selected.clear();
            $('#kss-props-panel').hide();
        }
        renderAll();
        updateSections();
        updateCount();
    }

    // ── Undo / Redo ────────────────────────────────────────────────────────
    function snapshot() {
        undoStack.push(JSON.stringify({ seats, elements }));
        if (undoStack.length > 50) undoStack.shift();
        redoStack = [];
    }

    function undo() {
        if (!undoStack.length) return;
        redoStack.push(JSON.stringify({ seats, elements }));
        const state = JSON.parse(undoStack.pop());
        seats    = state.seats;
        elements = state.elements || [];
        selected.clear();
        selElem = null;
        hideElemPanel();
        renderAll();
        updateSections();
        updateCount();
    }

    function redo() {
        if (!redoStack.length) return;
        undoStack.push(JSON.stringify({ seats, elements }));
        const state = JSON.parse(redoStack.pop());
        seats    = state.seats;
        elements = state.elements || [];
        selected.clear();
        selElem = null;
        hideElemPanel();
        renderAll();
        updateSections();
        updateCount();
    }

    // ── Save ───────────────────────────────────────────────────────────────
    $('#kss-save-layout').on('click', function (e) {
        e.preventDefault();
        const toSave = seats.map(s => {
            const copy = Object.assign({}, s);
            if (copy.id < 0) delete copy.id;
            return copy;
        });
        $('#kss-seats-json').val(JSON.stringify(toSave));
        $('#kss-elements-json').val(JSON.stringify(elements));
        // Clear undo stack so beforeunload doesn't block form submission.
        undoStack = [];
        redoStack = [];
        $('#kss-save-layout-form').submit();
    });

    window.addEventListener('beforeunload', function (e) {
        if (undoStack.length) {
            e.preventDefault();
            e.returnValue = KSS_Editor.i18n.unsaved;
        }
    });

    // ── Helpers ────────────────────────────────────────────────────────────
    function svgPoint(e) {
        const pt = svg.createSVGPoint();
        pt.x = e.clientX; pt.y = e.clientY;
        return pt.matrixTransform(svg.getScreenCTM().inverse());
    }

    function applyTransform() {
        layer.setAttribute('transform', `translate(${panX},${panY}) scale(${scale})`);
    }

    function fitToCanvas() {
        scale = 1; panX = 0; panY = 0;
        applyTransform();
    }

    // ── Hall / Venue switcher ──────────────────────────────────────────────
    const hallSwitcher = document.getElementById('kss-hall-switcher');
    if (hallSwitcher) {
        hallSwitcher.addEventListener('change', function () {
            const id = this.value;
            if (id) window.location.href = KSS_Editor.ajax_url.replace('admin-ajax.php', 'admin.php')
                + '?page=kss-seat-map-editor&hall_id=' + id;
        });
    }

    // ── Blocking editor (separate mode) ───────────────────────────────────
    function initBlockingEditor() {
        if (typeof KSS_Blocking === 'undefined') return;
        const bCanvas = document.getElementById('kss-blocking-canvas');
        if (!bCanvas) return;

        const VARIANTS = [
            { label: 'Blokované', bg: '#b71c1c', txt: '#fff' },
            { label: 'Cena 1',    bg: '#f0f0f0', txt: '#333' },  // default gray = unassigned
            { label: 'Cena 2',    bg: '#6a1b9a', txt: '#fff' },
            { label: 'Cena 3',    bg: '#e65100', txt: '#fff' },
            { label: 'Cena 4',    bg: '#00695c', txt: '#fff' },
        ];

        let activeVariant = 0;
        let bSeats = KSS_Blocking.seats || [];

        // bBlocked: Map<seat_id(number), variant(0-4)>
        let bBlocked = new Map();
        const initData = KSS_Blocking.blocked || {};
        Object.keys(initData).forEach(sid => bBlocked.set(+sid, +initData[sid]));

        // Variant buttons
        const VARIANT_BORDER = ['#b71c1c', '#999999', '#6a1b9a', '#e65100', '#00695c'];

        document.querySelectorAll('.kss-bl-variant-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                activeVariant = +this.dataset.variant;
                const v  = VARIANTS[activeVariant];
                const bc = VARIANT_BORDER[activeVariant];
                document.querySelectorAll('.kss-bl-variant-btn').forEach(function (b) {
                    const bi = +b.dataset.variant;
                    b.style.background  = '';
                    b.style.color       = VARIANT_BORDER[bi];
                    b.style.borderColor = VARIANT_BORDER[bi];
                    b.classList.remove('active');
                });
                this.style.background  = bc;
                this.style.color       = v.txt;
                this.style.borderColor = bc;
                this.classList.add('active');
            });
        });

        const bLayer = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        bCanvas.appendChild(bLayer);

        function seatColors(sid) {
            if (!bBlocked.has(sid)) return { bg: '#f0f0f0', stroke: '#999', txt: '#333' };
            const v = VARIANTS[ bBlocked.get(sid) ];
            return { bg: v.bg, stroke: '#fff', txt: v.txt };
        }

        function renderBlocking() {
            bLayer.innerHTML = '';
            bSeats.forEach(function (s) {
                const sid = +s.id;
                const col = seatColors(sid);
                const g   = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                g.setAttribute('transform', `translate(${s.x_pos},${s.y_pos})`);
                g.style.cursor = 'pointer';

                const c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                c.setAttribute('r', 9);
                c.setAttribute('fill',         col.bg);
                c.setAttribute('stroke',       col.stroke);
                c.setAttribute('stroke-width', 1);
                g.appendChild(c);

                const t = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                t.setAttribute('text-anchor',       'middle');
                t.setAttribute('dominant-baseline', 'central');
                t.setAttribute('font-size',         '6');
                t.setAttribute('fill',              col.txt);
                t.setAttribute('pointer-events',    'none');
                t.textContent = s.seat_label || s.seat_number;
                g.appendChild(t);

                g.addEventListener('click', function () {
                    if (activeVariant === 1) {
                        // Cena 1 = default/unassigned → remove explicit assignment
                        bBlocked.delete(sid);
                    } else if (bBlocked.has(sid) && bBlocked.get(sid) === activeVariant) {
                        // Click same variant again → remove
                        bBlocked.delete(sid);
                    } else {
                        bBlocked.set(sid, activeVariant);
                    }
                    renderBlocking();
                    updateCounter();
                });

                bLayer.appendChild(g);
            });

            // Fit viewBox to content so seats always fill the fixed canvas box
            if (bSeats.length) {
                const xs  = bSeats.map(s => +s.x_pos);
                const ys  = bSeats.map(s => +s.y_pos);
                const pad = 20;
                const vx  = Math.min(...xs) - pad;
                const vy  = Math.min(...ys) - pad;
                const vw  = Math.max(...xs) - vx + pad;
                const vh  = Math.max(...ys) - vy + pad;
                bCanvas.setAttribute('viewBox', `${vx} ${vy} ${vw} ${vh}`);
                bCanvas.setAttribute('width',  Math.min(vw, 760));
                bCanvas.setAttribute('height', Math.min(vh, 520));
            }
        }

        function updateCounter() {
            document.getElementById('kss-bl-counter').textContent = bBlocked.size + ' priradených';
        }

        function serializeData() {
            const pairs = [];
            // Variant 1 (Cena 1) is the default — no need to store it explicitly
            bBlocked.forEach(function (variant, sid) {
                if (variant !== 1) pairs.push([sid, variant]);
            });
            document.getElementById('kss-blocking-data-json').value = JSON.stringify(pairs);
        }

        document.getElementById('kss-blocking-form').addEventListener('submit', serializeData);

        document.getElementById('kss-bl-select-all').addEventListener('click', function () {
            bSeats.forEach(function (s) { bBlocked.set(+s.id, activeVariant); });
            renderBlocking();
            updateCounter();
        });

        document.getElementById('kss-bl-clear-all').addEventListener('click', function () {
            bBlocked.clear();
            renderBlocking();
            updateCounter();
        });

        // Venue → halls cascade
        const venueSelect = document.getElementById('kss-bl-venue-select');
        const hallSelect  = document.getElementById('kss-bl-hall-select');
        if (venueSelect) {
            venueSelect.addEventListener('change', function () {
                const venueId = this.value;
                hallSelect.innerHTML = '<option value="">– Vybrať sálu –</option>';
                bSeats   = [];
                bBlocked = new Map();
                renderBlocking();
                updateCounter();
                if (!venueId) return;
                $.get(ajaxurl, { action: 'kss_get_halls', venue_id: venueId, nonce: KSS_Admin.nonce }, function (r) {
                    if (!r.success) return;
                    r.data.forEach(function (h) {
                        const opt = document.createElement('option');
                        opt.value = h.id;
                        opt.textContent = h.name;
                        hallSelect.appendChild(opt);
                    });
                });
            });
        }

        hallSelect.addEventListener('change', function () {
            const hallId = this.value;
            if (!hallId) return;
            $.get(ajaxurl, { action: 'kss_get_seats', hall_id: hallId, nonce: KSS_Blocking.nonce }, function (r) {
                if (!r.success) return;
                bSeats   = r.data;
                bBlocked = new Map();
                renderBlocking();
                updateCounter();
            });
        });

        renderBlocking();
        updateCounter();
    }

})(jQuery);
