<?php
defined( 'ABSPATH' ) || exit;

class KSS_POS {

    public static function init(): void {
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_kss_pos_sell',        [ __CLASS__, 'ajax_sell' ] );
        add_action( 'wp_ajax_kss_pos_reserve',     [ __CLASS__, 'ajax_reserve' ] );
        add_action( 'wp_ajax_kss_pos_cancel',      [ __CLASS__, 'ajax_cancel' ] );
        add_action( 'wp_ajax_kss_pos_print',       [ __CLASS__, 'ajax_print_pdf' ] );
        add_action( 'wp_ajax_kss_pos_event_seats', [ __CLASS__, 'ajax_event_seats' ] );
        // Frontend AJAX login (no privilege required — user is not yet logged in).
        add_action( 'wp_ajax_nopriv_kss_pos_login', [ __CLASS__, 'ajax_login' ] );
        add_action( 'wp_ajax_kss_pos_login',        [ __CLASS__, 'ajax_login' ] );
        add_action( 'wp_ajax_kss_pos_history',      [ __CLASS__, 'ajax_history' ] );

        // Redirect cashier away from WP dashboard after login.
        add_action( 'wp_login', [ __CLASS__, 'redirect_cashier' ], 10, 2 );
    }

    public static function enqueue( string $hook ): void {
        $page = sanitize_key( $_GET['page'] ?? '' );
        if ( strpos( $hook, 'kss-pos' ) === false && $page !== 'kss-pos' ) return;

        wp_enqueue_style(  'kss-pos', KSS_PLUGIN_URL . 'assets/css/pos.css', [], KSS_VERSION );
        wp_enqueue_script( 'kss-seat-renderer', KSS_PLUGIN_URL . 'assets/js/kss-seat-renderer.js', [], KSS_VERSION, true );
        wp_enqueue_script( 'kss-pos', KSS_PLUGIN_URL . 'assets/js/seat-map-pos.js', [ 'jquery', 'kss-seat-renderer' ], KSS_VERSION, true );
        wp_localize_script( 'kss-pos', 'KSS_POS', [
            'ajax_url'  => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'kss_pos' ),
            'print_url' => admin_url( 'admin-ajax.php?action=kss_pos_print&nonce=' . wp_create_nonce( 'kss_pos' ) ),
        ] );
    }

    public static function redirect_cashier( string $user_login, WP_User $user ): void {
        if ( in_array( 'kss_cashier', (array)$user->roles ) ) {
            // Prefer frontend pokladna page; fall back to WP admin POS.
            $page = get_page_by_path( 'pokladna' );
            $url  = $page ? get_permalink( $page ) : admin_url( 'admin.php?page=kss-pos' );
            wp_redirect( $url );
            exit;
        }
    }

    public static function page_pos(): void {
        if ( ! current_user_can( 'kss_pos' ) ) {
            wp_die( esc_html__( 'Nedostatočné oprávnenia.', KSS_TEXT_DOMAIN ) );
        }

        $event_id  = (int) ( $_GET['event_id'] ?? 0 );
        $events    = KSS_Event::get_all( [ 'status' => 'active' ] );
        $event     = $event_id ? KSS_Event::get( $event_id ) : null;
        $prices    = $event_id ? KSS_Event::get_prices( $event_id ) : [];
        $discounts = $event_id ? KSS_DB::get_event_discounts( $event_id ) : [];

        require KSS_PLUGIN_DIR . 'admin/views/pos/pos.php';
    }

    // -----------------------------------------------------------------------
    // AJAX handlers
    // -----------------------------------------------------------------------

    /** Sell tickets immediately (POS cash/card). */
    public static function ajax_sell(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_send_json_error( 'Unauthorized' );

        $data    = self::parse_sale_request();
        $method  = ( $_POST['payment'] ?? 'cash' ) === 'card' ? 'card' : 'cash';
        $order_id = KSS_Order::create(
            $data['event_id'], 'pos', $method, $data['items'],
            sanitize_text_field( $_POST['customer_name'] ?? '' ),
            sanitize_text_field( $_POST['customer_phone'] ?? '' ),
            get_current_user_id(), 'paid'
        );

        if ( ! $order_id ) {
            wp_send_json_error( __( 'Objednávku sa nepodarilo vytvoriť.', KSS_TEXT_DOMAIN ) );
        }

        wp_send_json_success( [
            'order_id'  => $order_id,
            'print_url' => admin_url( 'admin-ajax.php?action=kss_pos_print&order_id=' . $order_id . '&nonce=' . wp_create_nonce( 'kss_pos' ) ),
        ] );
    }

    /** Create a reservation from POS. */
    public static function ajax_reserve(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_send_json_error( 'Unauthorized' );

        $data     = self::parse_sale_request();
        $order_id = KSS_Order::reserve(
            $data['event_id'], 'pos', $data['items'],
            sanitize_text_field( $_POST['customer_name'] ?? '' ),
            sanitize_text_field( $_POST['customer_phone'] ?? '' ),
            get_current_user_id(), false
        );

        if ( ! $order_id ) {
            wp_send_json_error( __( 'Rezerváciu sa nepodarilo vytvoriť.', KSS_TEXT_DOMAIN ) );
        }

        wp_send_json_success( [ 'order_id' => $order_id ] );
    }

    /** Cancel an order (STORNO). */
    public static function ajax_cancel(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_send_json_error( 'Unauthorized' );

        $order_id = (int)( $_POST['order_id'] ?? 0 );
        KSS_Order::cancel( $order_id );
        wp_send_json_success();
    }

    /** Stream a ticket PDF for printing. */
    public static function ajax_print_pdf(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_die( 'Unauthorized' );

        $order_id = (int)( $_GET['order_id'] ?? $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) wp_die( 'Missing order_id' );

        $tickets = KSS_DB::get_tickets_for_order( $order_id );
        // Enrich each ticket with event/order data.
        $order = KSS_DB::get_order( $order_id );
        $event = $order ? KSS_DB::get_event( (int)$order->event_id ) : null;
        foreach ( $tickets as &$t ) {
            if ( $event ) {
                $t->event_title  = $event->title;
                $t->date_start   = $event->date_start;
                $t->time_start   = $event->time_start;
                $t->venue_name   = $event->venue_name;
                $t->hall_name    = $event->hall_name;
            }
            if ( ! empty( $t->discount_id ) ) {
                $disc = KSS_DB::get_discount( (int)$t->discount_id );
                $t->discount_name = $disc ? $disc->name : '';
            }
            $t->customer_name = $order->customer_name ?? '';
        }
        unset( $t );

        $pdf = KSS_PDF::generate_tickets( $tickets );
        if ( ! $pdf ) {
            wp_die( esc_html__( 'PDF knižnica nie je nainštalovaná.', KSS_TEXT_DOMAIN ) );
        }

        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: inline; filename="vstupenky-' . $order_id . '.pdf"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        echo $pdf;
        exit;
    }

    /** Return seat+status data for a given event (for POS map). */
    public static function ajax_event_seats(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_send_json_error( 'Unauthorized' );

        $event_id  = (int)( $_GET['event_id'] ?? 0 );
        $seats     = KSS_Seat::get_for_event( $event_id );
        $sold      = KSS_DB::count_sold_tickets( $event_id );
        $event     = KSS_Event::get( $event_id );
        $prices    = $event_id ? KSS_Event::get_prices( $event_id )       : [];
        $discounts = $event_id ? KSS_DB::get_event_discounts( $event_id ) : [];
        $hall_id   = $event ? (int)$event->hall_id : 0;
        $elements  = $hall_id ? get_option( 'kss_hall_elements_' . $hall_id, [] ) : [];
        wp_send_json_success( [
            'seats'     => $seats,
            'sold'      => $sold,
            'capacity'  => $event ? (int)$event->total_capacity : 0,
            'is_unnum'  => $event ? (bool)$event->is_unnumbered : false,
            'title'     => $event ? $event->title : '',
            'date'      => $event ? date_i18n( 'd.m.Y H:i', strtotime( $event->date_start . ' ' . $event->time_start ) ) : '',
            'venue'     => $event ? ( $event->venue_name ?? '' ) : '',
            'prices'    => array_values( $prices ),
            'discounts' => array_values( array_map( function($d) { return (array)$d; }, $discounts ) ),
            'elements'  => array_values( (array)$elements ),
        ] );
    }

    // -----------------------------------------------------------------------

    /** POS history (reservations / sales) for frontend tabs. */
    public static function ajax_history(): void {
        check_ajax_referer( 'kss_pos', 'nonce' );
        if ( ! current_user_can( 'kss_pos' ) ) wp_send_json_error( 'Unauthorized' );

        $type = sanitize_key( $_GET['type'] ?? 'all' );
        $rows = KSS_DB::get_pos_history( $type, 200 );
        wp_send_json_success( $rows );
    }

    /** Frontend AJAX login for the /pokladna page. */
    public static function ajax_login(): void {
        check_ajax_referer( 'kss_pos_login', 'nonce' );

        $creds = [
            'user_login'    => sanitize_text_field( $_POST['log'] ?? '' ),
            'user_password' => $_POST['pwd'] ?? '',
            'remember'      => false,
        ];

        $user = wp_signon( $creds, is_ssl() );

        if ( is_wp_error( $user ) ) {
            wp_send_json_error( __( 'Nesprávne meno alebo heslo.', KSS_TEXT_DOMAIN ) );
        }

        if ( ! user_can( $user, 'kss_pos' ) ) {
            wp_logout();
            wp_send_json_error( __( 'Tento účet nemá prístup k pokladni.', KSS_TEXT_DOMAIN ) );
        }

        wp_send_json_success();
    }

    // -----------------------------------------------------------------------

    private static function parse_sale_request(): array {
        $event_id = (int)( $_POST['event_id'] ?? 0 );
        $items    = [];

        $seat_ids    = array_map( 'intval',  (array)( $_POST['seat_ids']     ?? [] ) );
        $price_tiers = array_map( 'intval',  (array)( $_POST['price_tiers']  ?? [] ) );
        $prices      = array_map( 'floatval',(array)( $_POST['prices']       ?? [] ) );
        $disc_ids    = (array)( $_POST['discount_ids'] ?? [] );

        foreach ( $seat_ids as $i => $sid ) {
            $items[] = [
                'seat_id'     => $sid ?: null,
                'price_tier'  => $price_tiers[ $i ] ?? 1,
                'price'       => $prices[ $i ]       ?? 0,
                'discount_id' => ( isset( $disc_ids[ $i ] ) && $disc_ids[ $i ] ) ? (int)$disc_ids[ $i ] : null,
            ];
        }

        return compact( 'event_id', 'items' );
    }
}
