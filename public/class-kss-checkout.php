<?php
defined( 'ABSPATH' ) || exit;

class KSS_Checkout {

    /**
     * AJAX: soft-hold seats, create pending order, return order_id for checkout form.
     * Called from JS before showing the checkout form.
     */
    public static function ajax_hold(): void {
        check_ajax_referer( 'kss_public', 'nonce' );

        $event_id    = (int)   ( $_POST['event_id']    ?? 0 );
        $seat_ids    = array_map( 'intval',   (array)( $_POST['seat_ids']    ?? [] ) );
        $price_tiers = array_map( 'intval',   (array)( $_POST['price_tiers'] ?? [] ) );
        $prices      = array_map( 'floatval', (array)( $_POST['prices']      ?? [] ) );
        $disc_ids    = (array)( $_POST['discount_ids'] ?? [] );

        if ( ! $event_id ) wp_send_json_error( 'event_id required' );

        // Conflict check.
        $statuses = KSS_DB::get_event_seat_statuses( $event_id );
        $taken    = array_column( (array)$statuses, 'seat_id' );
        if ( $seat_ids && array_intersect( $seat_ids, $taken ) ) {
            wp_send_json_error( __( 'Niektoré miesta sú už obsadené. Skúste znova.', KSS_TEXT_DOMAIN ) );
        }

        $items = [];
        foreach ( $seat_ids as $i => $sid ) {
            $items[] = [
                'seat_id'     => $sid ?: null,
                'price_tier'  => $price_tiers[ $i ] ?? 1,
                'price'       => $prices[ $i ]       ?? 0,
                'discount_id' => ( isset( $disc_ids[ $i ] ) && $disc_ids[ $i ] ) ? (int)$disc_ids[ $i ] : null,
            ];
        }

        $order_id = KSS_Order::reserve( $event_id, 'online', $items, '', '', 0, true );
        if ( ! $order_id ) {
            wp_send_json_error( __( 'Chyba pri rezervácii.', KSS_TEXT_DOMAIN ) );
        }

        // URL to checkout form page (current page + order param).
        $checkout_url = add_query_arg( 'kss_order', $order_id, get_permalink() );

        wp_send_json_success( [
            'order_id'     => $order_id,
            'checkout_url' => $checkout_url,
            'expires_in'   => 600,
        ] );
    }

    /**
     * Handle checkout form POST (customer info + payment).
     * Called from the checkout.php view.
     */
    public static function handle_checkout(): void {
        if ( empty( $_POST['kss_checkout_nonce'] ) || ! wp_verify_nonce( $_POST['kss_checkout_nonce'], 'kss_checkout' ) ) {
            wp_die( 'Security check failed' );
        }

        $order_id = (int)( $_POST['order_id'] ?? 0 );
        $order    = KSS_DB::get_order( $order_id );

        if ( ! $order || $order->status !== 'pending' ) {
            wp_die( esc_html__( 'Objednávka nie je platná alebo vypršala.', KSS_TEXT_DOMAIN ) );
        }

        $name  = sanitize_text_field( $_POST['customer_name']  ?? '' );
        $phone = sanitize_text_field( $_POST['customer_phone'] ?? '' );

        // Update customer info.
        KSS_DB::update( KSS_DB::orders(), [
            'customer_name'  => $name,
            'customer_phone' => $phone,
        ], [ 'id' => $order_id ] );

        // Initiate payment.
        $gateway = KSS_Payment::gateway();
        $result  = $gateway->initiate( $order_id, (float)$order->total );

        if ( isset( $result['error'] ) ) {
            wp_die( esc_html( $result['error'] ) );
        }

        // Generate a one-time download key and store temporarily.
        $dl_key = wp_generate_password( 32, false );
        update_option( 'kss_dl_key_' . $order_id, $dl_key, false );

        wp_redirect( $result['redirect_url'] . '&kss_dl_key=' . urlencode( $dl_key ) );
        exit;
    }
}

// Hook the checkout form submission.
add_action( 'init', function () {
    if ( isset( $_POST['kss_checkout_nonce'] ) ) {
        KSS_Checkout::handle_checkout();
    }
} );
