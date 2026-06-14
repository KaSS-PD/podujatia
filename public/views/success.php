<?php defined( 'ABSPATH' ) || exit;
$order    = KSS_DB::get_order( $order_id );
$dl_key   = sanitize_text_field( $_GET['kss_dl_key'] ?? '' );
$dl_url   = '';
if ( $order && $dl_key ) {
    $stored = get_option( 'kss_dl_key_' . $order_id );
    if ( $stored && hash_equals( $stored, $dl_key ) ) {
        $dl_url = add_query_arg( [
            'action'   => 'kss_download_ticket',
            'order_id' => $order_id,
            'key'      => $dl_key,
        ], admin_url( 'admin-ajax.php' ) );
    }
}
?>
<div class="kss-success-wrap">
    <div class="kss-success-icon">✓</div>
    <h2><?php esc_html_e( 'Platba úspešná!', KSS_TEXT_DOMAIN ); ?></h2>
    <p><?php esc_html_e( 'Ďakujeme za nákup. Vaše vstupenky sú pripravené na stiahnutie.', KSS_TEXT_DOMAIN ); ?></p>

    <?php if ( $dl_url ) : ?>
        <a href="<?php echo esc_url( $dl_url ); ?>" class="kss-btn kss-btn-primary kss-btn-large" download>
            ⬇ <?php esc_html_e( 'Stiahnuť vstupenky (PDF)', KSS_TEXT_DOMAIN ); ?>
        </a>
    <?php else : ?>
        <p class="kss-warning"><?php esc_html_e( 'Odkaz na stiahnutie nie je dostupný.', KSS_TEXT_DOMAIN ); ?></p>
    <?php endif; ?>

    <p style="margin-top:20px">
        <a href="<?php echo esc_url( remove_query_arg( [ 'kss_order', 'kss_success', 'kss_dl_key' ] ) ); ?>">
            ← <?php esc_html_e( 'Späť na podujatia', KSS_TEXT_DOMAIN ); ?>
        </a>
    </p>
</div>
