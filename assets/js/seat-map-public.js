/* KSS Public — online ticket purchase */
(function ($) {
    'use strict';

    if (typeof KSS_EventData === 'undefined') return;

    const D    = KSS_EventData;
    let cart   = [];
    let renderer = null;

    // -----------------------------------------------------------------------
    // Load seat map via REST for numbered events
    // -----------------------------------------------------------------------
    if (!D.is_unnum && D.event_id) {
        fetch(KSS_Public.rest_url + 'events/' + D.event_id + '/seats', {
            headers: { 'X-WP-Nonce': KSS_Public.nonce }
        })
        .then(r => r.json())
        .then(data => renderPublicMap(data.seats || [], data.prices || []))
        .catch(console.error);
    }

    function renderPublicMap(seats, prices) {
        const svgEl   = document.getElementById('kss-pub-seat-map');
        const layerEl = document.getElementById('kss-pub-seats-layer');
        if (!svgEl || !layerEl) return;

        // Filter to online-visible seats only.
        const visibleSeats = seats.filter(s => s.visible_online);

        const statusMap = {};
        visibleSeats.forEach(function (s) {
            statusMap[+s.id] = s.booking_status || 'free';
        });

        if (!renderer) {
            renderer = new KSSSeatRenderer(svgEl, layerEl, { canvasW: 700, coordMode: true });
        }

        renderer.render(visibleSeats, function (seat) {
            const idx = cart.findIndex(ci => ci.seat_id === +seat.id);
            if (idx >= 0) {
                cart.splice(idx, 1);
                renderer.selectSeat(seat.id, false);
            } else {
                const price = priceForTier(+seat.price_tier, prices);
                const pName = priceNameForTier(+seat.price_tier, prices);
                cart.push({
                    seat_id:       +seat.id,
                    seat_label:    (seat.row_label || '') + ' ' + seat.seat_number,
                    price_tier:    +seat.price_tier,
                    base_price:    price,
                    price:         price,
                    price_name:    pName,
                    discount_id:   null,
                    discount_name: '',
                });
                renderer.selectSeat(seat.id, true);
            }
            renderPublicCart();
        });

        renderer.setStatus(statusMap);
    }

    function priceForTier(tier, prices) {
        const p = (prices || D.prices).find(p => +p.tier === tier);
        return p ? +p.price : 0;
    }

    function priceNameForTier(tier, prices) {
        const p = (prices || D.prices).find(p => +p.tier === tier);
        return p ? p.name : '';
    }

    // -----------------------------------------------------------------------
    // Unnumbered: quantity selector
    // -----------------------------------------------------------------------
    $(document).on('change', '.kss-qty-input', function () {
        const row   = $(this).closest('.kss-pub-price-row');
        const tier  = +row.data('tier');
        const price = +row.data('price');
        const qty   = Math.max(0, +$(this).val());
        const pRow  = D.prices.find(p => +p.tier === tier);

        cart = cart.filter(ci => ci.price_tier !== tier);
        for (let i = 0; i < qty; i++) {
            cart.push({
                seat_id:       null,
                seat_label:    (pRow ? pRow.name : 'Tier ' + tier) + ' #' + (i + 1),
                price_tier:    tier,
                base_price:    price,
                price:         price,
                price_name:    pRow ? pRow.name : '',
                discount_id:   null,
                discount_name: '',
            });
        }
        renderPublicCart();
    });

    // -----------------------------------------------------------------------
    // Cart
    // -----------------------------------------------------------------------
    function renderPublicCart() {
        const tbody = document.getElementById('kss-pub-cart-items');
        if (!tbody) return;
        tbody.innerHTML = '';
        let total = 0;

        cart.forEach(function (item, i) {
            const tr = document.createElement('tr');
            tr.innerHTML =
                `<td>${item.seat_label}</td>` +
                `<td>${item.price_name || ''}</td>` +
                `<td>${fmtPrice(item.price)}</td>` +
                `<td>${item.discount_name || ''}</td>` +
                `<td><button type="button" class="kss-btn-rm" data-idx="${i}">×</button></td>`;
            tbody.appendChild(tr);
            total += item.price;
        });

        const el = document.getElementById('kss-pub-total');
        if (el) el.textContent = fmtPrice(total);

        const cartEl = document.getElementById('kss-pub-cart');
        if (cartEl) cartEl.style.display = cart.length ? 'block' : 'none';
    }

    $(document).on('click', '.kss-btn-rm', function () {
        const idx  = +$(this).data('idx');
        const item = cart[idx];
        if (item && item.seat_id && renderer) {
            renderer.selectSeat(item.seat_id, false);
        }
        cart.splice(idx, 1);
        renderPublicCart();
    });

    // -----------------------------------------------------------------------
    // Discount
    // -----------------------------------------------------------------------
    $('#kss-pub-discount-sel').on('change', function () {
        const sel   = $(this);
        const dtype = sel.find(':selected').data('type');
        const dval  = +sel.find(':selected').data('value');
        const dname = sel.find(':selected').text().trim();
        const did   = +sel.val();

        cart.forEach(function (item) {
            item.discount_id   = did || null;
            item.discount_name = did ? dname : '';
            if (!did)                 item.price = item.base_price;
            else if (dtype === 'zero')    item.price = 0;
            else if (dtype === 'percent') item.price = Math.max(0, item.base_price * (1 - dval / 100));
            else if (dtype === 'fixed')   item.price = Math.max(0, item.base_price - dval);
        });
        renderPublicCart();
    });

    // -----------------------------------------------------------------------
    // Checkout: soft-hold → redirect to checkout form
    // -----------------------------------------------------------------------
    $('#kss-pub-checkout').on('click', function () {
        if (!cart.length) return;

        const payload = {
            action:       'kss_public_hold',
            nonce:        KSS_Public.ajax_nonce,
            event_id:     D.event_id,
            seat_ids:     cart.map(i => i.seat_id || 0),
            price_tiers:  cart.map(i => i.price_tier),
            prices:       cart.map(i => i.price),
            discount_ids: cart.map(i => i.discount_id || ''),
        };

        $.post(KSS_Public.ajax_url, payload, function (r) {
            if (!r.success) { alert(r.data || 'Chyba'); return; }
            window.location.href = r.data.checkout_url;
        }).fail(function () { alert('Sieťová chyba.'); });
    });

    // -----------------------------------------------------------------------
    function fmtPrice(v) {
        return (+v).toFixed(2).replace('.', ',') + ' €';
    }

})(jQuery);
