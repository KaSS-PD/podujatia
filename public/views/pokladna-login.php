<?php defined( 'ABSPATH' ) || exit; ?>
<div class="kss-pos-login-screen">
    <div class="kss-pos-login-box">
        <div class="kss-pos-login-logo">Pokladňa KaSS</div>

        <form id="kss-login-form" autocomplete="on">
            <div class="kss-pos-login-field">
                <label for="kss-login-user"><?php esc_html_e( 'Používateľské meno', KSS_TEXT_DOMAIN ); ?></label>
                <input type="text" id="kss-login-user" name="log" autocomplete="username" required>
            </div>
            <div class="kss-pos-login-field">
                <label for="kss-login-pass"><?php esc_html_e( 'Heslo', KSS_TEXT_DOMAIN ); ?></label>
                <input type="password" id="kss-login-pass" name="pwd" autocomplete="current-password" required>
            </div>
            <div id="kss-login-error" class="kss-pos-login-error" style="display:none"></div>
            <button type="submit" id="kss-login-btn" class="kss-pos-login-btn">
                <?php esc_html_e( 'Prihlásiť sa', KSS_TEXT_DOMAIN ); ?>
            </button>
        </form>
    </div>
</div>

<script>
(function(){
    var form    = document.getElementById('kss-login-form');
    var btn     = document.getElementById('kss-login-btn');
    var errBox  = document.getElementById('kss-login-error');
    var ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
    var nonce   = <?php echo wp_json_encode( $login_nonce ); ?>;

    form.addEventListener('submit', function(e){
        e.preventDefault();
        btn.disabled    = true;
        btn.textContent = '<?php echo esc_js( __( 'Prihlasujem…', KSS_TEXT_DOMAIN ) ); ?>';
        errBox.style.display = 'none';

        var data = new FormData();
        data.append('action', 'kss_pos_login');
        data.append('nonce',  nonce);
        data.append('log',    document.getElementById('kss-login-user').value);
        data.append('pwd',    document.getElementById('kss-login-pass').value);

        fetch(ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(resp){
                if ( resp.success ) {
                    window.location.reload();
                } else {
                    errBox.textContent   = resp.data || '<?php echo esc_js( __( 'Chyba pri prihlásení.', KSS_TEXT_DOMAIN ) ); ?>';
                    errBox.style.display = 'block';
                    btn.disabled    = false;
                    btn.textContent = '<?php echo esc_js( __( 'Prihlásiť sa', KSS_TEXT_DOMAIN ) ); ?>';
                    document.getElementById('kss-login-pass').value = '';
                }
            })
            .catch(function(){
                errBox.textContent   = '<?php echo esc_js( __( 'Sieťová chyba. Skúste znova.', KSS_TEXT_DOMAIN ) ); ?>';
                errBox.style.display = 'block';
                btn.disabled    = false;
                btn.textContent = '<?php echo esc_js( __( 'Prihlásiť sa', KSS_TEXT_DOMAIN ) ); ?>';
            });
    });
})();
</script>
