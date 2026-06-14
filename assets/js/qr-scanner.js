/* KSS Entry Validation — QR camera scanner using jsQR */
(function ($) {
    'use strict';

    const video    = document.getElementById('kss-camera-video');
    const canvas   = document.getElementById('kss-camera-canvas');
    if (!video || !canvas) return;

    const ctx      = canvas.getContext('2d');
    let scanning   = false;
    let lastHash   = '';

    // Start camera.
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
        .then(function (stream) {
            video.srcObject = stream;
            video.play();
            scanning = true;
            requestAnimationFrame(tick);
            document.getElementById('kss-scan-indicator').textContent = 'Skenovanie…';
        })
        .catch(function () {
            document.getElementById('kss-scan-indicator').textContent = 'Kamera nedostupná — použite manuálne zadanie.';
        });

    function tick() {
        if (!scanning) return;
        if (video.readyState !== video.HAVE_ENOUGH_DATA) { requestAnimationFrame(tick); return; }

        canvas.width  = video.videoWidth;
        canvas.height = video.videoHeight;
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

        const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const code      = jsQR(imageData.data, imageData.width, imageData.height, { inversionAttempts: 'dontInvert' });

        if (code && code.data && code.data !== lastHash) {
            lastHash = code.data;
            validate(code.data);
        }

        requestAnimationFrame(tick);
    }

    // Manual input.
    document.getElementById('kss-manual-submit').addEventListener('click', function () {
        const code = document.getElementById('kss-manual-code').value.trim();
        if (!code) return;
        validate(code);
        document.getElementById('kss-manual-code').value = '';
    });

    document.getElementById('kss-manual-code').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') document.getElementById('kss-manual-submit').click();
    });

    // -----------------------------------------------------------------------
    function validate(hash) {
        $.post(KSS_Entry.ajax_url, {
            action:   'kss_entry_scan',
            nonce:    KSS_Entry.nonce,
            qr_hash:  hash,
        }, function (r) {
            if (!r.success) { showResult('invalid', null); return; }
            showResult(r.data.result, r.data.ticket);
        }).fail(function () {
            showResult('error', null);
        });
    }

    function showResult(result, ticket) {
        const wrap = document.getElementById('kss-vstup-result');
        const box  = document.getElementById('kss-result-box');
        const icon = document.getElementById('kss-result-icon');
        const info = document.getElementById('kss-result-info');

        wrap.style.display = 'block';
        box.className      = 'kss-result-box kss-result-' + result;

        if (result === 'valid') {
            icon.textContent = '✓';
            info.innerHTML   = ticket
                ? `<strong>${ticket.event_title || ''}</strong><br>` +
                  `${ticket.row_label || ''} ${ticket.seat_label || ''}<br>` +
                  `${ticket.customer_name || ''}`
                : 'Platná vstupenka';
        } else if (result === 'already_used') {
            icon.textContent = '✗';
            info.textContent = 'Vstupenka už bola použitá!';
        } else {
            icon.textContent = '?';
            info.textContent = 'Neplatná vstupenka.';
        }

        // Auto-hide after 4 seconds and resume scanning.
        setTimeout(function () {
            wrap.style.display = 'none';
            lastHash = '';
        }, 4000);
    }

    document.getElementById('kss-result-next').addEventListener('click', function () {
        document.getElementById('kss-vstup-result').style.display = 'none';
        lastHash = '';
    });

})(jQuery);
