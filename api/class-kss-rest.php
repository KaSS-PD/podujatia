<?php
defined( 'ABSPATH' ) || exit;

class KSS_REST {

    private const NS = 'kss/v1';

    public static function init(): void {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    public static function register_routes(): void {
        register_rest_route( self::NS, '/events', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_events' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NS, '/events/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_event' ],
            'permission_callback' => '__return_true',
            'args'                => [ 'id' => [ 'sanitize_callback' => 'absint' ] ],
        ] );

        register_rest_route( self::NS, '/events/(?P<id>\d+)/seats', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_event_seats' ],
            'permission_callback' => '__return_true',
            'args'                => [ 'id' => [ 'sanitize_callback' => 'absint' ] ],
        ] );

        register_rest_route( self::NS, '/seats/hold', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'hold_seats' ],
            'permission_callback' => [ __CLASS__, 'nonce_check' ],
        ] );

        register_rest_route( self::NS, '/tickets/validate', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'validate_ticket' ],
            'permission_callback' => [ __CLASS__, 'entry_cap_check' ],
        ] );
    }

    // -----------------------------------------------------------------------
    // Permission callbacks
    // -----------------------------------------------------------------------

    public static function nonce_check( WP_REST_Request $req ): bool {
        return (bool) wp_verify_nonce( $req->get_header( 'X-WP-Nonce' ) ?? '', 'wp_rest' );
    }

    public static function entry_cap_check( WP_REST_Request $req ): bool {
        return self::nonce_check( $req ) && current_user_can( 'kss_entry' );
    }

    // -----------------------------------------------------------------------
    // Handlers
    // -----------------------------------------------------------------------

    public static function get_events( WP_REST_Request $req ): WP_REST_Response {
        $events = KSS_Event::get_all( [ 'is_online' => true, 'status' => 'active' ] );
        $data   = array_map( [ __CLASS__, 'format_event' ], $events );
        return new WP_REST_Response( $data, 200 );
    }

    public static function get_event( WP_REST_Request $req ): WP_REST_Response|WP_Error {
        $event = KSS_Event::get( $req['id'] );
        if ( ! $event ) return new WP_Error( 'not_found', 'Event not found', [ 'status' => 404 ] );
        return new WP_REST_Response( self::format_event( $event ), 200 );
    }

    public static function get_event_seats( WP_REST_Request $req ): WP_REST_Response|WP_Error {
        $event = KSS_Event::get( $req['id'] );
        if ( ! $event ) return new WP_Error( 'not_found', 'Event not found', [ 'status' => 404 ] );

        $seats  = KSS_Seat::get_for_event( $req['id'] );
        $prices = KSS_Event::get_prices( $req['id'] );

        return new WP_REST_Response( [
            'seats'  => $seats,
            'prices' => $prices,
        ], 200 );
    }

    /**
     * Soft-reserve seats (10-minute hold) during checkout.
     * Body: { event_id, seat_ids[], price_tiers[], prices[] }
     */
    public static function hold_seats( WP_REST_Request $req ): WP_REST_Response|WP_Error {
        $params   = $req->get_json_params();
        $event_id = (int)( $params['event_id'] ?? 0 );
        if ( ! $event_id ) return new WP_Error( 'invalid', 'event_id required', [ 'status' => 400 ] );

        $seat_ids    = array_map( 'intval',   $params['seat_ids']    ?? [] );
        $price_tiers = array_map( 'intval',   $params['price_tiers'] ?? [] );
        $prices      = array_map( 'floatval', $params['prices']      ?? [] );

        // Check seats are still free.
        $statuses = KSS_DB::get_event_seat_statuses( $event_id );
        $taken    = array_column( (array)$statuses, 'seat_id' );
        $conflict = array_intersect( $seat_ids, $taken );
        if ( $conflict ) {
            return new WP_Error( 'conflict', 'Some seats are no longer available', [ 'status' => 409 ] );
        }

        $items = [];
        foreach ( $seat_ids as $i => $sid ) {
            $items[] = [
                'seat_id'    => $sid,
                'price_tier' => $price_tiers[ $i ] ?? 1,
                'price'      => $prices[ $i ]       ?? 0,
                'discount_id'=> null,
            ];
        }

        $order_id = KSS_Order::reserve( $event_id, 'online', $items, '', '', 0, true );
        if ( ! $order_id ) return new WP_Error( 'error', 'Could not create hold', [ 'status' => 500 ] );

        return new WP_REST_Response( [
            'order_id'   => $order_id,
            'expires_in' => 600, // seconds
        ], 200 );
    }

    /**
     * Validate a QR ticket hash for entry.
     * Body: { qr_hash }
     */
    public static function validate_ticket( WP_REST_Request $req ): WP_REST_Response {
        $params  = $req->get_json_params();
        $hash    = sanitize_text_field( $params['qr_hash'] ?? '' );
        $scanner = get_current_user_id();
        $result  = KSS_Ticket::validate_entry( $hash, $scanner );
        return new WP_REST_Response( $result, 200 );
    }

    // -----------------------------------------------------------------------
    // Formatters
    // -----------------------------------------------------------------------

    private static function format_event( object $event ): array {
        $cover_url = $event->cover_image_id
            ? wp_get_attachment_image_url( (int)$event->cover_image_id, 'medium' )
            : '';
        return [
            'id'          => (int)$event->id,
            'title'       => $event->title,
            'date_start'  => $event->date_start,
            'time_start'  => substr( $event->time_start, 0, 5 ),
            'venue_name'  => $event->venue_name,
            'hall_name'   => $event->hall_name,
            'is_unnumbered' => (bool)(int)$event->is_unnumbered,
            'cover_url'   => $cover_url,
            'available'   => KSS_Event::available_online( $event ),
            'online_open' => KSS_Event::is_online_open( $event ),
        ];
    }
}
