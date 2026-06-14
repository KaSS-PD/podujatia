<?php defined( 'ABSPATH' ) || exit; ?>
<div class="kss-vstup-wrap" id="kss-vstup-app">

    <div class="kss-vstup-header">
        <h2><?php esc_html_e( 'Vstupná kontrola', KSS_TEXT_DOMAIN ); ?></h2>
        <p class="kss-vstup-user"><?php echo esc_html( wp_get_current_user()->display_name ); ?></p>
    </div>

    <!-- Camera QR scanner -->
    <div class="kss-vstup-camera-wrap" id="kss-camera-wrap">
        <video id="kss-camera-video" autoplay muted playsinline style="width:100%;max-width:480px;border-radius:8px"></video>
        <canvas id="kss-camera-canvas" style="display:none"></canvas>
        <div class="kss-scan-indicator" id="kss-scan-indicator"><?php esc_html_e( 'Namieriť kameru na QR kód', KSS_TEXT_DOMAIN ); ?></div>
    </div>

    <div class="kss-vstup-or"><span><?php esc_html_e( 'alebo', KSS_TEXT_DOMAIN ); ?></span></div>

    <!-- Manual code input -->
    <div class="kss-vstup-manual">
        <input type="text" id="kss-manual-code" placeholder="<?php esc_attr_e( 'Zadať kód manuálne', KSS_TEXT_DOMAIN ); ?>" class="kss-input kss-input-manual">
        <button type="button" class="kss-btn kss-btn-primary" id="kss-manual-submit"><?php esc_html_e( 'Overiť', KSS_TEXT_DOMAIN ); ?></button>
    </div>

    <!-- Result display -->
    <div class="kss-vstup-result" id="kss-vstup-result" style="display:none">
        <div class="kss-result-box" id="kss-result-box">
            <div class="kss-result-icon" id="kss-result-icon"></div>
            <div class="kss-result-info" id="kss-result-info"></div>
        </div>
        <button type="button" class="kss-btn" id="kss-result-next"><?php esc_html_e( 'Ďalší', KSS_TEXT_DOMAIN ); ?></button>
    </div>

</div>
