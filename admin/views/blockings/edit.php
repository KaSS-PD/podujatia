<?php defined( 'ABSPATH' ) || exit;
$is_new = ! $blocking;
?>
<div class="wrap kss-wrap kss-blocking-editor">
    <h1><?php echo $is_new ? esc_html__( 'Nové blokovanie', KSS_TEXT_DOMAIN ) : esc_html__( 'Upraviť blokovanie', KSS_TEXT_DOMAIN ); ?></h1>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="kss-blocking-form">
        <?php wp_nonce_field( 'kss_save_blocking' ); ?>
        <input type="hidden" name="action"      value="kss_save_blocking">
        <input type="hidden" name="blocking_id" value="<?php echo $blocking ? (int)$blocking->id : 0; ?>">
        <input type="hidden" name="blocking_data_json" id="kss-blocking-data-json" value="">

        <div class="kss-blocking-top">
            <label><strong><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></strong>
                <input type="text" name="name" class="regular-text" value="<?php echo esc_attr( $blocking->name ?? '' ); ?>" required>
            </label>
            &nbsp;&nbsp;
            <label><strong><?php esc_html_e( 'Priestor', KSS_TEXT_DOMAIN ); ?></strong>
                <select id="kss-bl-venue-select">
                    <option value=""><?php esc_html_e( '– Vybrať priestor –', KSS_TEXT_DOMAIN ); ?></option>
                    <?php foreach ( $venues as $v ) : ?>
                        <option value="<?php echo (int)$v->id; ?>" <?php selected( $venue_id, $v->id ); ?>><?php echo esc_html( $v->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            &nbsp;&nbsp;
            <label><strong><?php esc_html_e( 'Sála', KSS_TEXT_DOMAIN ); ?></strong>
                <select name="hall_id" id="kss-bl-hall-select">
                    <option value=""><?php esc_html_e( '– Vybrať sálu –', KSS_TEXT_DOMAIN ); ?></option>
                    <?php foreach ( $halls as $h ) : ?>
                        <option value="<?php echo (int)$h->id; ?>" <?php selected( $blocking->hall_id ?? $hall_id, $h->id ); ?>><?php echo esc_html( $h->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="kss-blocking-layout">
            <div class="kss-canvas-wrap">
                <!-- Variant toolbar -->
                <div class="kss-canvas-toolbar" style="flex-wrap:wrap;gap:6px 4px">
                    <strong style="align-self:center;margin-right:4px"><?php esc_html_e( 'Varianta:', KSS_TEXT_DOMAIN ); ?></strong>
                    <button type="button" class="button kss-bl-variant-btn active" data-variant="0"
                            style="background:#b71c1c;color:#fff;border-color:#b71c1c">&#x1F6AB; <?php esc_html_e( 'Blokované', KSS_TEXT_DOMAIN ); ?></button>
                    <button type="button" class="button kss-bl-variant-btn" data-variant="1"
                            style="border-color:#999;color:#666">&#x1F3F7; <?php esc_html_e( 'Cena 1', KSS_TEXT_DOMAIN ); ?></button>
                    <button type="button" class="button kss-bl-variant-btn" data-variant="2"
                            style="border-color:#6a1b9a;color:#6a1b9a">&#x1F3F7; <?php esc_html_e( 'Cena 2', KSS_TEXT_DOMAIN ); ?></button>
                    <button type="button" class="button kss-bl-variant-btn" data-variant="3"
                            style="border-color:#e65100;color:#e65100">&#x1F3F7; <?php esc_html_e( 'Cena 3', KSS_TEXT_DOMAIN ); ?></button>
                    <button type="button" class="button kss-bl-variant-btn" data-variant="4"
                            style="border-color:#00695c;color:#00695c">&#x1F3F7; <?php esc_html_e( 'Cena 4', KSS_TEXT_DOMAIN ); ?></button>
                    <span style="flex:1"></span>
                    <button type="button" class="button" id="kss-bl-select-all"><?php esc_html_e( 'Vybrať všetky', KSS_TEXT_DOMAIN ); ?></button>
                    <button type="button" class="button" id="kss-bl-clear-all"><?php esc_html_e( 'Zrušiť výber', KSS_TEXT_DOMAIN ); ?></button>
                    <span class="kss-bl-counter" id="kss-bl-counter">0 <?php esc_html_e( 'priradených', KSS_TEXT_DOMAIN ); ?></span>
                </div>
                <svg id="kss-blocking-canvas" width="620" height="520" style="border:1px solid #ccc;background:#f9f9f9;display:block"></svg>
                <div class="kss-canvas-legend" style="flex-wrap:wrap;gap:6px 12px">
                    <span class="kss-legend-item kss-legend-free"><?php esc_html_e( 'Voľné', KSS_TEXT_DOMAIN ); ?></span>
                    <span class="kss-legend-item" style="color:#b71c1c"><?php esc_html_e( 'Blokované', KSS_TEXT_DOMAIN ); ?></span>
                    <span class="kss-legend-item" style="color:#999"><?php esc_html_e( 'Cena 1 (predvolená)', KSS_TEXT_DOMAIN ); ?></span>
                    <span class="kss-legend-item" style="color:#6a1b9a"><?php esc_html_e( 'Cena 2', KSS_TEXT_DOMAIN ); ?></span>
                    <span class="kss-legend-item" style="color:#e65100"><?php esc_html_e( 'Cena 3', KSS_TEXT_DOMAIN ); ?></span>
                    <span class="kss-legend-item" style="color:#00695c"><?php esc_html_e( 'Cena 4', KSS_TEXT_DOMAIN ); ?></span>
                </div>
            </div>
        </div>

        <p class="submit">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Uložiť blokovanie', KSS_TEXT_DOMAIN ); ?></button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-blockings' ) ); ?>" class="button"><?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?></a>
        </p>
    </form>
</div>

<script>
var KSS_Blocking = {
    seats:   <?php echo wp_json_encode( array_values( $seats ) ); ?>,
    blocked: <?php echo wp_json_encode( (object) $blocked ); ?>,
    nonce:   '<?php echo wp_create_nonce( 'kss_editor' ); ?>'
};
</script>
