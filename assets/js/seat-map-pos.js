/* KSS POS — cashier interface */
(function ($) {
    'use strict';

    const D = KSS_POS_Data;

    let cart       = [];
    let payment    = 'cash';
    let eventSeats = [];
    let renderer   = null;

    // -----------------------------------------------------------------------
    // Tab switching
    // -----------------------------------------------------------------------
    $('.kss-pos-tab').on('click', function () {
        const tab = $(this).data('tab');
        $('.kss-pos-tab').removeClass('active');
        $(this).addClass('active');
        $('.kss-tab-panel').attr('hidden', true);
        $('#kss-tab-' + tab).removeAttr('hidden');

        if (tab === 'rezervacie') loadHistory('reservations', 'rezervacie');
        if (tab === 'predaj')     loadHistory('sales',        'predaj');
    });

    // -----------------------------------------------------------------------
    // Event list — row click → load event via AJAX and switch panels
    // -----------------------------------------------------------------------
    $(document).on('click', '.kss-event-row', function () {
        const id = +$(this).data('event-id');
        if (!id) return;
        openEvent(id);
    });

    // Legacy dropdown (admin POS)
    $('#kss-pos-event-switcher').on('change', function () {
        const id = +$(this).val();
        if (id) openEvent(id);
    });

    function openEvent(id) {
        $.get(D.ajax_url, { action: 'kss_pos_event_seats', event_id: id, nonce: D.nonce }, function (r) {
            if (!r.success) { alert('Chyba pri načítaní podujatia.'); return; }
            const data = r.data;

            D.event_id  = id;
            D.is_unnum  = !!data.is_unnum;
            D.prices    = data.prices    || [];
            D.discounts = data.discounts || [];

            $('#kss-map-title').text(data.title || '');
            $('#kss-map-meta').text((data.date || '') + (data.venue ? '  •  ' + data.venue : ''));

            // Rebuild discount select
            const sel = $('#kss-discount-select');
            sel.empty().append('<option value="">– bez zľavy –</option>');
            D.discounts.forEach(function (d) {
                sel.append(`<option value="${+d.id}" data-type="${esc(d.type)}" data-value="${+d.value}">${esc(d.name)}</option>`);
            });

            cart = [];
            renderCart();

            if (D.is_unnum) {
                // Populate unnumbered price table
                const tbody = $('#kss-unnumbered-tbody');
                tbody.empty();
                D.prices.forEach(function (p) {
                    tbody.append(
                        `<tr class="kss-price-row" data-tier="${+p.tier}" data-price="${+p.price}">
                            <td>${esc(p.name || 'Tier ' + p.tier)}</td>
                            <td>${fmtPrice(p.price)}</td>
                            <td><input type="number" class="kss-qty-input" value="0" min="0" style="width:60px;text-align:center"></td>
                            <td><button type="button" class="kss-add-qty">+</button></td>
                        </tr>`
                    );
                });
                $('#kss-numbered-panel').hide();
                $('#kss-unnumbered-panel').show();
            } else {
                eventSeats = data.seats || [];
                renderPOSMap(eventSeats);
                renderPOSElements(data.elements || []);
                updateStatusBar(data);
                $('#kss-unnumbered-panel').hide();
                $('#kss-numbered-panel').show();
            }

            $('#kss-event-list-panel').hide();
            $('#kss-map-panel').css('display', 'flex');
        }).fail(function () { alert('Sieťová chyba.'); });
    }

    // Back button — return to event list
    $('#kss-map-back').on('click', function () {
        D.event_id = 0;
        cart = [];
        if (renderer) { renderer.clearSelection(); }
        renderCart();
        $('#kss-map-panel').hide();
        $('#kss-event-list-panel').show();
    });

    // -----------------------------------------------------------------------
    // Date filters
    // -----------------------------------------------------------------------
    $(document).on('click', '.kss-date-filter', function () {
        $('.kss-date-filter').removeClass('active');
        $(this).addClass('active');
        filterEvents();
    });

    $('#kss-event-search').on('input', filterEvents);

    function filterEvents() {
        const filter  = $('.kss-date-filter.active').data('filter') || 'all';
        const search  = ($('#kss-event-search').val() || '').toLowerCase();

        $('#kss-event-tbody tr.kss-event-row').each(function () {
            const row     = $(this);
            const date    = row.data('date')  || '';
            const month   = row.data('month') || '';
            const name    = row.data('name')  || '';

            let show = true;
            if (filter === 'today')    show = date  === D.today;
            if (filter === 'tomorrow') show = date  === D.tomorrow;
            if (filter === 'month')    show = month === D.this_mon;
            if (search) show = show && name.includes(search);

            row.toggle(show);
        });
    }

    // -----------------------------------------------------------------------
    // History loader
    // -----------------------------------------------------------------------
    function loadHistory(type, panel) {
        const loading = $('#kss-' + panel + '-loading');
        const table   = $('#kss-' + panel + '-table');
        const tbody   = $('#kss-' + panel + '-tbody');
        loading.show(); table.hide(); tbody.empty();

        $.get(D.ajax_url, { action: 'kss_pos_history', type: type, nonce: D.nonce }, function (r) {
            loading.hide();
            if (!r.success || !r.data.length) {
                loading.text('Žiadne záznamy.').show();
                return;
            }
            r.data.forEach(function (o) {
                const date    = o.created_at ? o.created_at.substring(0, 16) : '–';
                const event   = o.event_title || '–';
                const name    = o.customer_name || '–';
                const tickets = o.ticket_count || 0;
                const total   = o.total_price ? fmtPrice(o.total_price) : '–';
                const badge   = o.status === 'paid'
                    ? '<span class="kss-history-badge paid">Predané</span>'
                    : '<span class="kss-history-badge reserved">Rezerv.</span>';
                const extra   = type === 'sales' ? (o.payment_method === 'card' ? 'Karta' : 'Hotovosť') : badge;

                tbody.append(
                    `<tr>
                        <td>${date}</td>
                        <td>${esc(name)}</td>
                        <td>${esc(event)}</td>
                        <td style="text-align:center">${tickets}</td>
                        <td>${total}</td>
                        <td>${extra}</td>
                    </tr>`
                );
            });
            table.show();
        }).fail(function () {
            loading.text('Chyba pri načítaní.').show();
        });
    }

    function esc(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    // -----------------------------------------------------------------------
    // Numbered seat map
    // -----------------------------------------------------------------------
    function renderPOSMap(seats) {
        const svgEl   = document.getElementById('kss-pos-seat-map');
        const layerEl = document.getElementById('kss-pos-seats-layer');
        if (!svgEl || !layerEl) return;

        const statusMap = {};
        seats.forEach(function (s) { statusMap[+s.id] = s.booking_status || 'free'; });

        if (!renderer) {
            renderer = new KSSSeatRenderer(svgEl, layerEl, { canvasW: 700, coordMode: true, darkBg: true, seatShape: 'rect' });
        }

        renderer.render(seats, function (seat) {
            const inCart = cart.findIndex(ci => ci.seat_id === +seat.id);
            if (inCart >= 0) {
                cart.splice(inCart, 1);
                renderer.selectSeat(seat.id, false);
            } else {
                const price = priceForTier(+seat.price_tier);
                cart.push({
                    seat_id:       +seat.id,
                    seat_label:    (seat.row_label || '') + ' ' + seat.seat_number,
                    price_tier:    +seat.price_tier,
                    base_price:    price,
                    price:         price,
                    discount_id:   null,
                    discount_name: '',
                });
                renderer.selectSeat(seat.id, true);
            }
            renderCart();
        });

        // Make SVG fill the full container width while preserving seat coordinates.
        const svgW = svgEl.getAttribute('width');
        const svgH = svgEl.getAttribute('height');
        if (svgW && svgH) {
            svgEl.setAttribute('viewBox', '0 0 ' + svgW + ' ' + svgH);
            svgEl.setAttribute('width',  '100%');
            svgEl.setAttribute('height', '100%');
            svgEl.style.maxHeight = '520px';
        }

        renderer.setStatus(statusMap);
    }

    function renderPOSElements(elements) {
        const elLayer = document.getElementById('kss-pos-elements-layer');
        if (!elLayer) return;
        elLayer.innerHTML = '';
        elements.forEach(function (el) {
            const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            g.setAttribute('transform', `translate(${el.x},${el.y})`);
            const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            rect.setAttribute('width',  el.width  || 100);
            rect.setAttribute('height', el.height || 40);
            rect.setAttribute('rx',     el.radius ?? 4);
            rect.setAttribute('fill',   el.fill   || '#37474f');
            g.appendChild(rect);
            if (el.text) {
                const txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                txt.setAttribute('x',                 (el.width || 100) / 2);
                txt.setAttribute('y',                 (el.height || 40) / 2);
                txt.setAttribute('text-anchor',       'middle');
                txt.setAttribute('dominant-baseline', 'central');
                txt.setAttribute('font-size',         el.fontSize || 11);
                txt.setAttribute('font-family',       'Arial, sans-serif');
                txt.setAttribute('font-weight',       'bold');
                txt.setAttribute('fill',              el.textColor || '#ffffff');
                txt.setAttribute('pointer-events',    'none');
                txt.textContent = el.text;
                g.appendChild(txt);
            }
            elLayer.appendChild(g);
        });
    }

    function priceForTier(tier) {
        const p = D.prices.find(p => +p.tier === tier);
        return p ? +p.price : 0;
    }

    function updateStatusBar(data) {
        const reserved = eventSeats.filter(s => s.booking_status === 'reserved').length;
        const free     = eventSeats.filter(s => s.booking_status === 'free').length;
        $('#kss-stat-free').text(free);
        $('#kss-stat-reserved').text(reserved);
        $('#kss-stat-sold').text(data.sold || 0);
        $('#kss-stat-selected').text(cart.length);
    }

    // -----------------------------------------------------------------------
    // Unnumbered
    // -----------------------------------------------------------------------
    $(document).on('click', '.kss-add-qty', function () {
        const input = $(this).closest('.kss-price-row').find('.kss-qty-input');
        input.val(+input.val() + 1).trigger('change');
    });

    $(document).on('change', '.kss-qty-input', function () {
        const row   = $(this).closest('.kss-price-row');
        const tier  = +row.data('tier');
        const price = +row.data('price');
        const qty   = Math.max(0, +$(this).val());
        const label = D.prices.find(p => +p.tier === tier);

        cart = cart.filter(ci => ci.price_tier !== tier);
        for (let i = 0; i < qty; i++) {
            cart.push({
                seat_id:       null,
                seat_label:    (label ? label.name : 'Tier ' + tier) + ' #' + (i + 1),
                price_tier:    tier,
                base_price:    price,
                price:         price,
                discount_id:   null,
                discount_name: '',
            });
        }
        renderCart();
    });

    // -----------------------------------------------------------------------
    // Cart
    // -----------------------------------------------------------------------
    function renderCart() {
        const tbody = document.getElementById('kss-cart-items');
        tbody.innerHTML = '';
        let total = 0;

        cart.forEach(function (item, i) {
            const tr = document.createElement('tr');
            tr.innerHTML =
                `<td>${esc(item.seat_label)}</td>` +
                `<td>${fmtPrice(item.price)}</td>` +
                `<td>${esc(item.discount_name || '—')}</td>` +
                `<td><button type="button" class="kss-cart-remove" data-idx="${i}">×</button></td>`;
            tbody.appendChild(tr);
            total += item.price;
        });

        document.getElementById('kss-cart-total-val').textContent = fmtPrice(total);
        $('#kss-stat-selected').text(cart.length);
        const has = cart.length > 0;
        $('#kss-btn-sell').prop('disabled', !has);
        $('#kss-btn-reserve').prop('disabled', !has);
        $('#kss-btn-slevy').prop('disabled', !has);
    }

    $(document).on('click', '.kss-cart-remove', function () {
        const idx  = +$(this).data('idx');
        const item = cart[idx];
        if (item && item.seat_id && renderer) renderer.selectSeat(item.seat_id, false);
        cart.splice(idx, 1);
        renderCart();
    });

    // -----------------------------------------------------------------------
    // Payment toggle
    // -----------------------------------------------------------------------
    $('.kss-btn-cash, .kss-btn-card').on('click', function () {
        payment = $(this).hasClass('kss-btn-cash') ? 'cash' : 'card';
        $('.kss-btn-payment').removeClass('active');
        $(this).addClass('active');
    });

    // -----------------------------------------------------------------------
    // Discounts
    // -----------------------------------------------------------------------
    $('#kss-btn-slevy').on('click', function () { $('#kss-discount-bar').toggle(); });

    $('#kss-apply-discount').on('click', function () {
        const sel    = $('#kss-discount-select');
        const discId = +sel.val();
        const dtype  = sel.find(':selected').data('type');
        const dvalue = +sel.find(':selected').data('value');
        const dname  = sel.find(':selected').text().trim();
        if (!discId) return;

        cart.forEach(function (item) {
            item.discount_id   = discId;
            item.discount_name = dname;
            if (dtype === 'zero')         item.price = 0;
            else if (dtype === 'percent') item.price = Math.max(0, item.base_price * (1 - dvalue / 100));
            else if (dtype === 'fixed')   item.price = Math.max(0, item.base_price - dvalue);
        });
        renderCart();
        $('#kss-discount-bar').hide();
    });

    // -----------------------------------------------------------------------
    // Sell / Reserve
    // -----------------------------------------------------------------------
    $('#kss-btn-sell').on('click', function () { if (cart.length) doSell('kss_pos_sell'); });
    $('#kss-btn-reserve').on('click', function () { if (cart.length) doSell('kss_pos_reserve'); });

    function doSell(action) {
        const payload = {
            action:         action,
            nonce:          D.nonce,
            event_id:       D.event_id,
            payment:        payment,
            seat_ids:       cart.map(i => i.seat_id    || 0),
            price_tiers:    cart.map(i => i.price_tier),
            prices:         cart.map(i => i.price),
            discount_ids:   cart.map(i => i.discount_id || ''),
            customer_name:  $('#kss-customer-name').val(),
            customer_phone: $('#kss-customer-phone').val(),
        };
        $.post(D.ajax_url, payload, function (r) {
            if (!r.success) { alert(r.data || 'Chyba'); return; }
            if (action === 'kss_pos_sell') {
                showPrintModal(r.data.order_id, r.data.print_url);
            } else {
                alert('Rezervácia vytvorená. ID: ' + r.data.order_id);
            }
            cart = [];
            if (renderer) renderer.clearSelection();
            renderCart();
            if (D.event_id) openEvent(D.event_id);
        }).fail(function () { alert('Sieťová chyba.'); });
    }

    // -----------------------------------------------------------------------
    // Storno
    // -----------------------------------------------------------------------
    $('#kss-btn-storno').on('click', function () {
        const orderId = prompt('Číslo objednávky (ID) na storno:');
        if (!orderId) return;
        if (!confirm('Stornovat objednávku #' + orderId + '?')) return;
        $.post(D.ajax_url, { action: 'kss_pos_cancel', nonce: D.nonce, order_id: +orderId }, function (r) {
            if (r.success) { alert('Stornované.'); if (D.event_id) openEvent(D.event_id); }
            else alert('Chyba: ' + r.data);
        });
    });

    // -----------------------------------------------------------------------
    // Print modal
    // -----------------------------------------------------------------------
    function showPrintModal(orderId, printUrl) {
        $('#kss-print-info').text('Objednávka #' + orderId);
        $('#kss-print-link').attr('href', printUrl);
        $('#kss-print-modal').addClass('kss-modal-open');
    }
    $('#kss-print-close').on('click', function () { $('#kss-print-modal').removeClass('kss-modal-open'); });

    // -----------------------------------------------------------------------
    function fmtPrice(v) { return (+v).toFixed(2).replace('.', ',') + ' €'; }

})(jQuery);
