/**
 * KSS Seat Map Renderer — grid-based, shared by POS and public frontend.
 * Renders seats in rows with labels on both sides, matching KSS Prievidza layout.
 *
 * Usage:
 *   var renderer = new KSSSeatRenderer(svgEl, layerEl, options);
 *   renderer.render(seats, onClickCallback);
 *   renderer.updateStatus(statusMap); // { seat_id: 'sold'|'reserved'|'free'|... }
 */

(function (global) {
    'use strict';

    // -----------------------------------------------------------------------
    // Constructor
    // -----------------------------------------------------------------------
    var EDITOR_SECTION_COLORS = {
        'PRÍZEMIE':         '#4caf50',
        'NULTÝ RAD':        '#ff9800',
        'PRÍSTAVKY':        '#9c27b0',
        'BALKÓN STRED':     '#2196f3',
        'BALKÓN ĽAVÝ BOK':  '#00bcd4',
        'BALKÓN PRAVÝ BOK': '#03a9f4',
        'PARKET':           '#f44336',
    };

    function KSSSeatRenderer(svgEl, layerEl, options) {
        this.svg   = svgEl;
        this.layer = layerEl;
        this.cfg   = Object.assign({
            seatW:      22,   // seat width px
            seatH:      19,   // seat height px
            seatGapX:   3,    // horizontal gap between seats
            rowGapY:    5,    // vertical gap between rows
            labelW:     34,   // width reserved for row label on each side
            aisleW:     0,    // gap between left and right halves (0 = no aisle)
            stageH:     28,   // stage bar height
            stagePad:   8,    // gap between stage and first row
            balkLabel:  28,   // balkón separator bar height
            balkGap:    10,   // gap around balkón separator
            wingOffset: 8,    // diagonal offset per row for wing sections
            canvasW:    700,
            darkBg:     false,
            editorMode: false,
            seatShape:  'circle',  // 'circle' or 'rect'
            onSelect:   null,
        }, options || {});

        this._seats     = [];
        this._statusMap = {}; // seat_id → status string
        this._selected  = new Set();
        this._nodes     = {}; // seat_id → { g, rect }
        this._onClick   = null;
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    KSSSeatRenderer.prototype.render = function (seats, onClick) {
        this._seats   = seats || [];
        this._onClick = onClick || null;
        this._draw();
    };

    KSSSeatRenderer.prototype.setStatus = function (statusMap) {
        this._statusMap = statusMap || {};
        this._refreshColors();
    };

    KSSSeatRenderer.prototype.selectSeat = function (seatId, selected) {
        if (selected) this._selected.add(+seatId);
        else          this._selected.delete(+seatId);
        this._refreshOneSeat(+seatId);
    };

    KSSSeatRenderer.prototype.clearSelection = function () {
        this._selected.clear();
        this._refreshColors();
    };

    // -----------------------------------------------------------------------
    // Drawing
    // -----------------------------------------------------------------------

    // -----------------------------------------------------------------------
    // Coordinate-based rendering (uses x_pos / y_pos from DB)
    // -----------------------------------------------------------------------
    KSSSeatRenderer.prototype._drawCoord = function () {
        var self   = this;
        var cfg    = this.cfg;
        var R      = 10;

        this.layer.innerHTML = '';
        this._nodes = {};

        if (!this._seats.length) return;

        var maxX = 0, maxY = 0;
        this._seats.forEach(function (s) {
            maxX = Math.max(maxX, +s.x_pos + R + 10);
            maxY = Math.max(maxY, +s.y_pos + R + 10);
        });

        this.svg.setAttribute('width',  Math.max(maxX, cfg.canvasW || 700));
        this.svg.setAttribute('height', maxY);

        this._seats.forEach(function (s) {
            var sid    = +s.id;
            var status = self._getStatus(sid);
            var colors = cfg.editorMode
                ? self._editorColors(s, status)
                : self._statusColors(status);

            var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            g.setAttribute('transform', 'translate(' + s.x_pos + ',' + s.y_pos + ')');
            g.setAttribute('data-seat-id', sid);
            g.style.cursor = (status === 'free' || cfg.editorMode) ? 'pointer' : 'default';

            var seatEl;
            var textY = 0;
            if (cfg.seatShape === 'rect') {
                // Theater seat: arch top + straight sides + rounded bottom corners.
                // Bounding box matches circle (R=10): x:-10..10, y:-10..10
                var aR = 10.25, aY = -2, bY = 10, cR = 3, W = R;
                var d  = 'M ' + (-W) + ' ' + aY +
                         ' A ' + aR + ' ' + aR + ' 0 0 1 ' + W + ' ' + aY +
                         ' L ' + W + ' ' + (bY - cR) +
                         ' Q ' + W + ' ' + bY + ' ' + (W - cR) + ' ' + bY +
                         ' L ' + (-(W - cR)) + ' ' + bY +
                         ' Q ' + (-W) + ' ' + bY + ' ' + (-W) + ' ' + (bY - cR) +
                         ' Z';
                seatEl = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                seatEl.setAttribute('d', d);
                textY  = 4; // center of the lower rectangular portion
            } else {
                seatEl = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                seatEl.setAttribute('r', R);
            }
            seatEl.setAttribute('fill',         colors.fill);
            seatEl.setAttribute('stroke',       colors.stroke);
            seatEl.setAttribute('stroke-width', cfg.editorMode ? '1' : '1.5');
            g.appendChild(seatEl);

            var txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
            txt.setAttribute('text-anchor',       'middle');
            txt.setAttribute('dominant-baseline', 'central');
            txt.setAttribute('y',                 textY);
            txt.setAttribute('font-size',         '7');
            txt.setAttribute('fill',              colors.textFill);
            txt.setAttribute('pointer-events',    'none');
            txt.textContent = s.seat_label || s.seat_number;
            g.appendChild(txt);

            if (self._onClick && (status === 'free' || cfg.editorMode)) {
                g.addEventListener('click', function (e) { self._onClick(s, g, seatEl, e); });
            }

            self.layer.appendChild(g);
            self._nodes[sid] = { g: g, rect: seatEl, txt: txt };
        });
    };

    KSSSeatRenderer.prototype._draw = function () {
        if (this.cfg.coordMode) { this._drawCoord(); return; }

        var self  = this;
        var cfg   = this.cfg;
        var stepX = cfg.seatW + cfg.seatGapX;
        var stepY = cfg.seatH + cfg.rowGapY;
        var CX    = cfg.canvasW / 2;

        this.layer.innerHTML = '';
        this._nodes = {};

        // Set canvas background
        if (cfg.darkBg) {
            this.svg.style.background = '#2a2a2a';
        }

        // Group seats: section → rowOrder → [seats]
        var sections = this._groupSeats(this._seats);

        var y = 0;

        // ── JAVISKO bar ──────────────────────────────────────────────
        this._addBar('JAVISKO', y, 380);
        y += cfg.stageH + cfg.stagePad;

        // ── PRÍZEMIE ─────────────────────────────────────────────────
        y = this._renderSection(sections, 'PRÍZEMIE', y, stepX, stepY, CX);

        // ── NULTÝ RAD ────────────────────────────────────────────────
        if (sections['NULTÝ RAD']) {
            y += 4;
            y = this._renderSection(sections, 'NULTÝ RAD', y, stepX, stepY, CX);
        }

        // ── PRÍSTAVKY ────────────────────────────────────────────────
        if (sections['PRÍSTAVKY']) {
            y += 4;
            y = this._renderSection(sections, 'PRÍSTAVKY', y, stepX, stepY, CX);
        }

        // ── BALKÓN separator ─────────────────────────────────────────
        y += cfg.balkGap;
        this._addBar('BALKÓN', y, 320);
        y += cfg.balkLabel + cfg.balkGap;

        var balkStart = y;

        // ── BALKÓN STRED ──────────────────────────────────────────────
        y = this._renderSection(sections, 'BALKÓN STRED', balkStart, stepX, stepY, CX);

        // ── BALKÓN ĽAVÝ BOK (left wing, diagonal) ────────────────────
        this._renderWing(sections, 'BALKÓN ĽAVÝ BOK', balkStart, stepX, stepY, CX, 'left');

        // ── BALKÓN PRAVÝ BOK (right wing, diagonal) ───────────────────
        this._renderWing(sections, 'BALKÓN PRAVÝ BOK', balkStart, stepX, stepY, CX, 'right');

        // ── Set SVG height ───────────────────────────────────────────
        var totalH = Math.max(y + 20, balkStart + 5 * stepY + 30);
        this.svg.setAttribute('height', totalH);
        this.svg.setAttribute('width',  cfg.canvasW);
    };

    // -----------------------------------------------------------------------
    // Render a named section (PRÍZEMIE, BALKÓN STRED, etc.)
    // Returns new y after all rows.
    // -----------------------------------------------------------------------
    KSSSeatRenderer.prototype._renderSection = function (sections, name, startY, stepX, stepY, CX) {
        var cfg      = this.cfg;
        var secRows  = sections[name];
        if (!secRows) return startY;

        var orders = Object.keys(secRows).map(Number).sort(function (a, b) { return a - b; });
        var y      = startY;

        for (var oi = 0; oi < orders.length; oi++) {
            var ro       = orders[oi];
            var rowSeats = secRows[ro];
            if (!rowSeats || !rowSeats.length) { y += stepY; continue; }

            var rowLabel = rowSeats[0].row_label || '';

            // Split into sides
            var leftSeats  = rowSeats.filter(function (s) { return s.seat_side === 'Ľ'; })
                                     .sort(function (a, b) { return +a.seat_number - +b.seat_number; });
            // Ľ side: ascending left-to-right → seat 1 on far left, seat n closest to center

            var rightSeats = rowSeats.filter(function (s) { return s.seat_side === 'P'; })
                                     .sort(function (a, b) { return +b.seat_number - +a.seat_number; });
            // P side: descending left-to-right → highest seat_number closest to center, seat 1 on far right

            var centerSeats = rowSeats.filter(function (s) { return s.seat_side === 'C'; })
                                      .sort(function (a, b) { return +a.seat_number - +b.seat_number; });

            // Row label — left
            if (rowLabel) {
                this._addLabel(rowLabel, cfg.labelW - 2, y + cfg.seatH / 2, 'end');
            }

            // Render Ľ seats (left half) — seat 1 at far left
            var nL = leftSeats.length;
            for (var li = 0; li < nL; li++) {
                var sx = CX - cfg.aisleW / 2 - (nL - li) * stepX + stepX / 2;
                this._renderSeat(leftSeats[li], sx, y);
            }

            // Render P seats (right half) — highest number at center
            for (var ri = 0; ri < rightSeats.length; ri++) {
                var sx2 = CX + cfg.aisleW / 2 + ri * stepX + stepX / 2;
                this._renderSeat(rightSeats[ri], sx2, y);
            }

            // Render C seats (center, for unnumbered or single-aisle rows)
            if (centerSeats.length) {
                var totalW = centerSeats.length * stepX;
                for (var ci = 0; ci < centerSeats.length; ci++) {
                    var sx3 = CX - totalW / 2 + ci * stepX + stepX / 2;
                    this._renderSeat(centerSeats[ci], sx3, y);
                }
            }

            // Row label — right
            if (rowLabel) {
                var rightEdge = CX + cfg.aisleW / 2 + Math.max(rightSeats.length, centerSeats.length) * stepX + 4;
                this._addLabel(rowLabel, rightEdge, y + cfg.seatH / 2, 'start');
            }

            y += stepY;
        }

        return y;
    };

    // -----------------------------------------------------------------------
    // Render a balkón wing (left or right, diagonal)
    // -----------------------------------------------------------------------
    KSSSeatRenderer.prototype._renderWing = function (sections, name, balkStart, stepX, stepY, CX, side) {
        var cfg      = this.cfg;
        var secRows  = sections[name];
        if (!secRows) return;

        var orders = Object.keys(secRows).map(Number).sort(function (a, b) { return a - b; });

        for (var oi = 0; oi < orders.length; oi++) {
            var ro       = orders[oi];
            var rowSeats = secRows[ro];
            if (!rowSeats || !rowSeats.length) continue;

            var rowLabel = rowSeats[0].row_label || '';
            var wy       = balkStart + oi * stepY;
            var n        = rowSeats.length;

            // Diagonal offset: rows closer to stage are farther from center
            var diagOffset = (orders.length - 1 - oi) * cfg.wingOffset;

            var seats = rowSeats.sort(function (a, b) { return +a.seat_number - +b.seat_number; });

            if (side === 'left') {
                // Wing occupies the area to the LEFT of balkón stred
                var stredNL = this._getMaxSeatsLeft(sections, 'BALKÓN STRED');
                var wingRightEdge = CX - cfg.aisleW / 2 - stredNL * stepX - 16 - diagOffset;
                var wingStartX    = wingRightEdge - n * stepX;

                for (var si = 0; si < seats.length; si++) {
                    this._renderSeat(seats[si], wingStartX + si * stepX + stepX / 2, wy);
                }
                if (rowLabel) {
                    this._addLabel(rowLabel, wingStartX - 3, wy + cfg.seatH / 2, 'end');
                }
            } else {
                // Wing occupies the area to the RIGHT of balkón stred
                var stredNR  = this._getMaxSeatsRight(sections, 'BALKÓN STRED');
                var wingLeft = CX + cfg.aisleW / 2 + stredNR * stepX + 16 + diagOffset;

                for (var sj = 0; sj < seats.length; sj++) {
                    this._renderSeat(seats[sj], wingLeft + sj * stepX + stepX / 2, wy);
                }
                if (rowLabel) {
                    this._addLabel(rowLabel, wingLeft + seats.length * stepX + 3, wy + cfg.seatH / 2, 'start');
                }
            }
        }
    };

    KSSSeatRenderer.prototype._getMaxSeatsLeft = function (sections, name) {
        var sec = sections[name];
        if (!sec) return 0;
        var max = 0;
        Object.values(sec).forEach(function (row) {
            var n = row.filter(function (s) { return s.seat_side === 'Ľ'; }).length;
            if (n > max) max = n;
        });
        return max;
    };

    KSSSeatRenderer.prototype._getMaxSeatsRight = function (sections, name) {
        var sec = sections[name];
        if (!sec) return 0;
        var max = 0;
        Object.values(sec).forEach(function (row) {
            var n = row.filter(function (s) { return s.seat_side === 'P' || s.seat_side === 'C'; }).length;
            if (n > max) max = n;
        });
        return max;
    };

    // -----------------------------------------------------------------------
    // Render one seat
    // -----------------------------------------------------------------------
    KSSSeatRenderer.prototype._renderSeat = function (seat, sx, sy) {
        var self    = this;
        var cfg     = this.cfg;
        var sid     = +seat.id;
        var status  = this._getStatus(sid);
        var colors  = this.cfg.editorMode ? this._editorColors(seat, status) : this._statusColors(status);

        var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('transform', 'translate(' + sx + ',' + (sy + cfg.seatH / 2) + ')');
        g.setAttribute('data-seat-id', sid);
        g.style.cursor = (status === 'free') ? 'pointer' : 'default';

        // Seat body (rounded rect — chair shape)
        var rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        rect.setAttribute('x',      -cfg.seatW / 2);
        rect.setAttribute('y',      -cfg.seatH / 2);
        rect.setAttribute('width',   cfg.seatW);
        rect.setAttribute('height',  cfg.seatH);
        rect.setAttribute('rx',      5);
        rect.setAttribute('ry',      5);
        rect.setAttribute('fill',    colors.fill);
        rect.setAttribute('stroke',  colors.stroke);
        rect.setAttribute('stroke-width', '1');
        g.appendChild(rect);

        // Seat number
        var txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        txt.setAttribute('text-anchor',        'middle');
        txt.setAttribute('dominant-baseline',  'central');
        txt.setAttribute('font-size',          '8');
        txt.setAttribute('font-weight',        'bold');
        txt.setAttribute('font-family',        'Arial, sans-serif');
        txt.setAttribute('fill',               colors.textFill);
        txt.setAttribute('pointer-events',     'none');
        txt.textContent = seat.seat_number;
        g.appendChild(txt);

        // Click handler — all seats in editorMode, only free in normal mode
        if (this._onClick && (status === 'free' || this.cfg.editorMode)) {
            g.addEventListener('click', function (e) {
                self._onClick(seat, g, rect, e);
            });
        }

        this.layer.appendChild(g);
        this._nodes[sid] = { g: g, rect: rect, txt: txt };
    };

    // -----------------------------------------------------------------------
    // Status & colors
    // -----------------------------------------------------------------------

    KSSSeatRenderer.prototype._getStatus = function (seatId) {
        if (this._selected.has(+seatId))      return 'selected';
        return this._statusMap[+seatId] || 'free';
    };

    KSSSeatRenderer.prototype._editorColors = function (seat, status) {
        if (status === 'selected') return { fill: '#ff9800', stroke: '#e65100', textFill: '#fff' };
        var fill = EDITOR_SECTION_COLORS[seat ? seat.section : ''] || '#90a4ae';
        return { fill: fill, stroke: 'rgba(255,255,255,0.6)', textFill: '#fff' };
    };

    KSSSeatRenderer.prototype._statusColors = function (status) {
        var dark = this.cfg.darkBg;
        switch (status) {
            case 'selected':      return { fill: '#ff9800', stroke: '#e65100',  textFill: '#fff' };
            case 'sold':          return { fill: '#c62828', stroke: '#7f0000',  textFill: '#fff' };
            case 'reserved':      return { fill: '#43a047', stroke: '#2e7d32',  textFill: '#fff' };
            case 'soft_reserved': return { fill: '#ffca28', stroke: '#f9a825',  textFill: '#333' };
            case 'blocked':       return { fill: '#546e7a', stroke: '#37474f',  textFill: '#aaa' };
            default:              return { fill: dark ? '#757575' : '#e0e0e0',
                                           stroke: dark ? '#9e9e9e' : '#bdbdbd',
                                           textFill: dark ? '#fff' : '#333' };
        }
    };

    KSSSeatRenderer.prototype._refreshColors = function () {
        var self = this;
        this._seats.forEach(function (seat) {
            self._refreshOneSeat(+seat.id);
        });
    };

    KSSSeatRenderer.prototype._refreshOneSeat = function (seatId) {
        var node = this._nodes[seatId];
        if (!node) return;
        var status = this._getStatus(seatId);
        var colors;
        if (this.cfg.editorMode) {
            var seat = this._seats.find(function (s) { return +s.id === seatId; });
            colors = this._editorColors(seat, status);
        } else {
            colors = this._statusColors(status);
        }
        node.rect.setAttribute('fill',   colors.fill);
        node.rect.setAttribute('stroke', colors.stroke);
        node.txt.setAttribute('fill',    colors.textFill);
        node.g.style.cursor = (status === 'free' || this.cfg.editorMode) ? 'pointer' : 'default';
    };

    // -----------------------------------------------------------------------
    // SVG helpers
    // -----------------------------------------------------------------------

    KSSSeatRenderer.prototype._addBar = function (text, y, width) {
        var cfg = this.cfg;
        var x   = (cfg.canvasW - width) / 2;

        var rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        rect.setAttribute('x',      x);
        rect.setAttribute('y',      y);
        rect.setAttribute('width',  width);
        rect.setAttribute('height', cfg.stageH > 28 ? cfg.stageH : 24);
        rect.setAttribute('rx',     4);
        rect.setAttribute('fill',   '#37474f');
        this.layer.appendChild(rect);

        var t = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        t.setAttribute('x',                  cfg.canvasW / 2);
        t.setAttribute('y',                  y + 12);
        t.setAttribute('text-anchor',        'middle');
        t.setAttribute('dominant-baseline',  'central');
        t.setAttribute('font-size',          '11');
        t.setAttribute('font-weight',        'bold');
        t.setAttribute('font-family',        'Arial, sans-serif');
        t.setAttribute('fill',               '#fff');
        t.setAttribute('letter-spacing',     '3');
        t.textContent = text;
        this.layer.appendChild(t);
    };

    KSSSeatRenderer.prototype._addLabel = function (text, x, y, anchor) {
        var t = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        t.setAttribute('x',                 x);
        t.setAttribute('y',                 y);
        t.setAttribute('text-anchor',       anchor || 'middle');
        t.setAttribute('dominant-baseline', 'central');
        t.setAttribute('font-size',         '10');
        t.setAttribute('font-family',       'Arial, sans-serif');
        t.setAttribute('fill',              this.cfg.darkBg ? '#aaa' : '#666');
        t.textContent = text;
        this.layer.appendChild(t);
    };

    // -----------------------------------------------------------------------
    // Group seats
    // -----------------------------------------------------------------------

    KSSSeatRenderer.prototype._groupSeats = function (seats) {
        var sections = {};
        seats.forEach(function (s) {
            var sec = s.section || 'unknown';
            var ro  = +s.row_order;
            if (!sections[sec])     sections[sec]     = {};
            if (!sections[sec][ro]) sections[sec][ro] = [];
            sections[sec][ro].push(s);
        });
        return sections;
    };

    // -----------------------------------------------------------------------
    // Export
    // -----------------------------------------------------------------------
    global.KSSSeatRenderer = KSSSeatRenderer;

})(window);
