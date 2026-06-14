<?php defined( 'ABSPATH' ) || exit;
/** @var object $order, array $tickets, object $event */
$total = array_sum( array_column( $tickets, 'price' ) );
?>
<div class="kss-checkout-wrap">
    <h2><?php esc_html_e( 'Dokončenie objednávky', KSS_TEXT_DOMAIN ); ?></h2>

    <div class="kss-checkout-summary">
        <h3><?php echo esc_html( $event->title ?? '' ); ?></h3>
        <p><?php echo esc_html( date_i18n( 'd. F Y, H:i', strtotime( ( $event->date_start ?? '' ) . ' ' . ( $event->time_start ?? '' ) ) ) ); ?></p>

        <table class="kss-checkout-table">
            <thead><tr>
                <th><?php esc_html_e( 'Miesto', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( $tickets as $t ) : ?>
                <tr>
                    <td><?php echo esc_html( trim( ( $t->row_label ?? '' ) . ' ' . ( $t->seat_label ?? '' ) ) ?: __( 'Vstupenka', KSS_TEXT_DOMAIN ) ); ?></td>
                    <td><?php echo esc_html( number_format( $t->price, 2, ',', ' ' ) . ' €' ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="kss-total-row">
                    <td><strong><?php esc_html_e( 'Spolu:', KSS_TEXT_DOMAIN ); ?></strong></td>
                    <td><strong><?php echo esc_html( number_format( $total, 2, ',', ' ' ) . ' €' ); ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="kss-checkout-timer">
        <?php esc_html_e( 'Vaše miesta sú rezervované po dobu:', KSS_TEXT_DOMAIN ); ?>
        <strong id="kss-checkout-timer">10:00</strong>
    </div>

    <form method="post" class="kss-checkout-form" id="kss-checkout-form">
        <?php wp_nonce_field( 'kss_checkout', 'kss_checkout_nonce' ); ?>
        <input type="hidden" name="order_id" value="<?php echo (int)$order->id; ?>">

        <div class="kss-form-row">
            <label for="customer_name"><?php esc_html_e( 'Meno a priezvisko *', KSS_TEXT_DOMAIN ); ?></label>
            <input type="text" name="customer_name" id="customer_name" class="kss-input" required
                   value="<?php echo esc_attr( $order->customer_name ?? '' ); ?>">
        </div>

        <div class="kss-form-row">
            <label for="customer_phone"><?php esc_html_e( 'Telefón *', KSS_TEXT_DOMAIN ); ?></label>
            <input type="tel" name="customer_phone" id="customer_phone" class="kss-input" required
                   value="<?php echo esc_attr( $order->customer_phone ?? '' ); ?>">
        </div>

        <p class="description"><?php esc_html_e( 'Vaše vstupenky obdržíte vo formáte PDF po zaplatení.', KSS_TEXT_DOMAIN ); ?></p>

        <div class="kss-checkout-actions">
            <button type="submit" class="kss-btn kss-btn-primary kss-btn-large">
                <?php printf( esc_html__( 'Zaplatiť %s', KSS_TEXT_DOMAIN ), esc_html( number_format( $total, 2, ',', ' ' ) . ' €' ) ); ?>
            </button>
            <a href="<?php echo esc_url( get_permalink() ); ?>" class="kss-btn">
                <?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?>
            </a>
        </div>
    </form>
</div>

<script>
(function(){
    // Countdown timer for soft hold (10 minutes).
    var expires = 600;
    var el = document.getElementById('kss-checkout-timer');
    var iv = setInterval(function(){
        expires--;
        if ( expires <= 0 ) {
            clearInterval(iv);
            el.textContent = '0:00';
            document.getElementById('kss-checkout-form').innerHTML =
                '<p style="color:red"><?php echo esc_js( __( 'Čas vypršal. Začnite odznova.', KSS_TEXT_DOMAIN ) ); ?></p>';
            return;
        }
        var m = Math.floor( expires / 60 );
        var s = expires % 60;
        el.textContent = m + ':' + (s < 10 ? '0' : '') + s;
    }, 1000 );
})();
</script>
