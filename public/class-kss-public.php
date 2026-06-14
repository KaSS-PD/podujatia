<?php
defined( 'ABSPATH' ) || exit;

class KSS_Public {

    public static function init(): void {
        add_shortcode( 'kss_tickets',   [ __CLASS__, 'shortcode_tickets' ] );
        add_shortcode( 'kss_vstup',     [ __CLASS__, 'shortcode_vstup' ] );
        add_shortcode( 'kss_pokladna',  [ __CLASS__, 'shortcode_pokladna' ] );
        add_shortcode( 'kss_produkcia', [ 'KSS_Prod_Admin', 'shortcode_produkcia' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_kss_public_hold',    [ 'KSS_Checkout', 'ajax_hold' ] );
        add_action( 'wp_ajax_nopriv_kss_public_hold', [ 'KSS_Checkout', 'ajax_hold' ] );
        add_action( 'wp_ajax_kss_entry_scan',         [ __CLASS__, 'ajax_entry_scan' ] );
        add_action( 'wp_ajax_kss_download_ticket',    [ __CLASS__, 'ajax_download_ticket' ] );
        add_action( 'wp_ajax_nopriv_kss_download_ticket', [ __CLASS__, 'ajax_download_ticket' ] );
    }

    public static function enqueue(): void {
        $content = is_page() ? ( get_post()->post_content ?? '' ) : '';

        // Skip on kss_event single pages — KSS_CPT::enqueue() handles those.
        if ( is_singular( 'kss_event' ) ) return;

        // POS (pokladna) assets — only on pages with the shortcode.
        if ( $content && has_shortcode( $content, 'kss_pokladna' ) ) {
            wp_enqueue_style(  'kss-pos', KSS_PLUGIN_URL . 'assets/css/pos.css', [], KSS_VERSION );
            wp_enqueue_style(  'kss-pos-frontend', KSS_PLUGIN_URL . 'assets/css/pos-frontend.css', [ 'kss-pos' ], KSS_VERSION );
            wp_enqueue_script( 'kss-seat-renderer', KSS_PLUGIN_URL . 'assets/js/kss-seat-renderer.js', [], KSS_VERSION, true );
            wp_enqueue_script( 'kss-pos', KSS_PLUGIN_URL . 'assets/js/seat-map-pos.js', [ 'jquery', 'kss-seat-renderer' ], KSS_VERSION, true );
            wp_localize_script( 'kss-pos', 'KSS_POS', [
                'ajax_url'  => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'kss_pos' ),
                'print_url' => admin_url( 'admin-ajax.php?action=kss_pos_print&nonce=' . wp_create_nonce( 'kss_pos' ) ),
            ] );
            return; // skip public assets on POS page
        }

        // Production module assets — only on pages with the shortcode.
        if ( $content && has_shortcode( $content, 'kss_produkcia' ) ) {
            if ( is_user_logged_in() && current_user_can( 'kss_prod' ) ) {
                wp_enqueue_media();
            }
            wp_enqueue_style(  'kss-prod', KSS_PLUGIN_URL . 'assets/css/prod.css', [], KSS_VERSION );
            wp_enqueue_style(  'kss-prod-frontend', KSS_PLUGIN_URL . 'assets/css/prod-frontend.css', [ 'kss-prod' ], KSS_VERSION );
            wp_enqueue_script( 'kss-prod', KSS_PLUGIN_URL . 'assets/js/prod.js', [ 'jquery' ], KSS_VERSION, true );
            wp_localize_script( 'kss-prod', 'KSS_Prod', [
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'kss_prod' ),
                'i18n'     => [
                    'upload_error'   => __( 'Nahrávanie zlyhalo.', KSS_TEXT_DOMAIN ),
                    'uploading'      => __( 'Nahrávam…', KSS_TEXT_DOMAIN ),
                    'choose_file'    => __( 'Vybrať súbor', KSS_TEXT_DOMAIN ),
                    'use_file'       => __( 'Použiť ako novú verziu', KSS_TEXT_DOMAIN ),
                    'confirm_delete' => __( 'Naozaj vymazať?', KSS_TEXT_DOMAIN ),
                ],
            ] );
            return; // skip public assets on production page
        }

        wp_enqueue_style(  'kss-public', KSS_PLUGIN_URL . 'assets/css/public.css', [], KSS_VERSION );
        wp_enqueue_script( 'kss-seat-renderer', KSS_PLUGIN_URL . 'assets/js/kss-seat-renderer.js', [], KSS_VERSION, true );
        wp_enqueue_script( 'kss-public', KSS_PLUGIN_URL . 'assets/js/seat-map-public.js', [ 'jquery', 'kss-seat-renderer' ], KSS_VERSION, true );
        wp_localize_script( 'kss-public', 'KSS_Public', [
            'ajax_url'  => admin_url( 'admin-ajax.php' ),
            'rest_url'  => rest_url( 'kss/v1/' ),
            'nonce'     => wp_create_nonce( 'wp_rest' ),
            'ajax_nonce'=> wp_create_nonce( 'kss_public' ),
        ] );

        // QR scanner on vstup shortcode pages.
        if ( $content && has_shortcode( $content, 'kss_vstup' ) ) {
            wp_enqueue_script( 'jsqr', 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js', [], '1.4.0', true );
            wp_enqueue_script( 'kss-qr-scanner', KSS_PLUGIN_URL . 'assets/js/qr-scanner.js', [ 'jsqr', 'jquery' ], KSS_VERSION, true );
            wp_localize_script( 'kss-qr-scanner', 'KSS_Entry', [
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'kss_entry' ),
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // Shortcode: [kss_tickets]
    // -----------------------------------------------------------------------

    public static function shortcode_tickets( array $atts ): string {
        $atts = shortcode_atts( [ 'event_id' => 0 ], $atts );
        // Allow overriding event_id via GET param (e.g. from "Kúpiť vstupenku" button on event page).
        if ( empty( $atts['event_id'] ) && ! empty( $_GET['event_id'] ) ) {
            $atts['event_id'] = (int) $_GET['event_id'];
        }

        ob_start();

        $order_id = (int)( $_GET['kss_order'] ?? 0 );
        $success  = isset( $_GET['kss_success'] );

        if ( $success && $order_id ) {
            require KSS_PLUGIN_DIR . 'public/views/success.php';
        } elseif ( $order_id && ! $success ) {
            // Show checkout form for a pending order.
            $order = KSS_DB::get_order( $order_id );
            if ( $order && $order->status === 'pending' ) {
                $tickets   = KSS_DB::get_tickets_for_order( $order_id );
                $event     = KSS_Event::get( (int)$order->event_id );
                $discounts = [];
                require KSS_PLUGIN_DIR . 'public/views/checkout.php';
            } else {
                require KSS_PLUGIN_DIR . 'public/views/events-list.php';
            }
        } elseif ( ! empty( $atts['event_id'] ) ) {
            $event_id = (int)$atts['event_id'];
            $event    = KSS_Event::get( $event_id );
            if ( $event && KSS_Event::is_online_open( $event ) ) {
                $prices    = KSS_Event::get_prices( $event_id );
                $discounts = KSS_DB::get_event_discounts( $event_id );
                require KSS_PLUGIN_DIR . 'public/views/event-detail.php';
            } else {
                require KSS_PLUGIN_DIR . 'public/views/events-list.php';
            }
        } else {
            require KSS_PLUGIN_DIR . 'public/views/events-list.php';
        }

        return ob_get_clean();
    }

    // -----------------------------------------------------------------------
    // Shortcode: [kss_vstup]
    // -----------------------------------------------------------------------

    public static function shortcode_vstup( array $atts ): string {
        if ( ! is_user_logged_in() || ! current_user_can( 'kss_entry' ) ) {
            return '<p>' . esc_html__( 'Pre prístup k vstupu sa prihláste.', KSS_TEXT_DOMAIN ) . '</p>';
        }
        ob_start();
        require KSS_PLUGIN_DIR . 'public/views/vstup.php';
        return ob_get_clean();
    }

    // -----------------------------------------------------------------------
    // Shortcode: [kss_pokladna]
    // -----------------------------------------------------------------------

    public static function shortcode_pokladna(): string {
        if ( ! is_user_logged_in() ) {
            $ajax_url   = admin_url( 'admin-ajax.php' );
            $login_nonce = wp_create_nonce( 'kss_pos_login' );
            ob_start();
            require KSS_PLUGIN_DIR . 'public/views/pokladna-login.php';
            return ob_get_clean();
        }

        if ( ! current_user_can( 'kss_pos' ) ) {
            return '<p>' . esc_html__( 'Nemáte oprávnenie na prístup k pokladni.', KSS_TEXT_DOMAIN ) . '</p>';
        }

        $event_id  = (int) ( $_GET['event_id'] ?? 0 );
        $events    = KSS_DB::get_events_with_stats( [ 'status' => 'active', 'show_on_pos' => 1 ] );
        $event     = $event_id ? KSS_Event::get( $event_id ) : null;
        $prices    = $event_id ? KSS_Event::get_prices( $event_id ) : [];
        $discounts = $event_id ? KSS_DB::get_event_discounts( $event_id ) : [];

        ob_start();
        require KSS_PLUGIN_DIR . 'public/views/pokladna.php';
        return ob_get_clean();
    }

    // -----------------------------------------------------------------------
    // AJAX: entry scan (from QR scanner)
    // -----------------------------------------------------------------------

    public static function ajax_entry_scan(): void {
        check_ajax_referer( 'kss_entry', 'nonce' );
        if ( ! current_user_can( 'kss_entry' ) ) wp_send_json_error( 'Unauthorized', 403 );

        $hash   = sanitize_text_field( $_POST['qr_hash'] ?? '' );
        $result = KSS_Ticket::validate_entry( $hash, get_current_user_id() );
        wp_send_json_success( $result );
    }

    // -----------------------------------------------------------------------
    // AJAX: download ticket PDF after successful payment
    // -----------------------------------------------------------------------

    public static function ajax_download_ticket(): void {
        $order_id = (int)( $_GET['order_id'] ?? 0 );
        $hash_key = sanitize_text_field( $_GET['key'] ?? '' );

        if ( ! $order_id ) wp_die( 'Missing order_id' );

        // Validate download key (stored in order meta during checkout).
        $stored_key = get_option( 'kss_dl_key_' . $order_id );
        if ( ! $stored_key || ! hash_equals( $stored_key, $hash_key ) ) {
            wp_die( 'Invalid download link.' );
        }

        $tickets = KSS_DB::get_tickets_for_order( $order_id );
        $order   = KSS_DB::get_order( $order_id );
        $event   = $order ? KSS_DB::get_event( (int)$order->event_id ) : null;

        foreach ( $tickets as &$t ) {
            if ( $event ) {
                $t->event_title = $event->title;
                $t->date_start  = $event->date_start;
                $t->time_start  = $event->time_start;
                $t->venue_name  = $event->venue_name;
                $t->hall_name   = $event->hall_name;
            }
            if ( ! empty( $t->discount_id ) ) {
                $disc = KSS_DB::get_discount( (int)$t->discount_id );
                $t->discount_name = $disc ? $disc->name : '';
            }
            $t->customer_name = $order->customer_name ?? '';
        }
        unset( $t );

        $pdf = KSS_PDF::generate_tickets( $tickets );
        if ( ! $pdf ) wp_die( 'PDF generation failed' );

        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="vstupenky-' . $order_id . '.pdf"' );
        echo $pdf;
        exit;
    }
}
