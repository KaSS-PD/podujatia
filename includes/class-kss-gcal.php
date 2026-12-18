<?php
/**
 * Synchronizácia podujatí (kss_events) do Google kalendára.
 *
 * Nahrádza doplnok „WCS Google Calendar Sync" (Kalendár sync), ktorý posielal
 * podujatia z rozvrhu WCS. Tento modul posiela podujatia pluginu Podujatia.
 *
 * Kým nie je zapnutý v nastaveniach (Podujatia → Google kalendár), nerobí nič.
 *
 *  - aktívne podujatie   → udalosť v kalendári (vytvorí / upraví)
 *  - zrušené podujatie   → udalosť sa v kalendári označí ako zrušená
 *  - koncept             → do kalendára sa neposiela (ak tam bolo, odstráni sa)
 *  - vymazané podujatie  → udalosť sa z kalendára vymaže
 */
defined( 'ABSPATH' ) || exit;

class KSS_GCal {

    // ---- Options ----
    const OPT_CLIENT_ID     = 'kss_gcal_client_id';
    const OPT_CLIENT_SECRET = 'kss_gcal_client_secret';
    const OPT_TOKEN         = 'kss_gcal_token';
    const OPT_CALENDAR      = 'kss_gcal_calendar_id';
    const OPT_ENABLED       = 'kss_gcal_enabled';
    const OPT_PAIR          = 'kss_gcal_pair';
    const OPT_JOB           = 'kss_gcal_sync_job';
    const OPT_LAST          = 'kss_gcal_last_result';

    // ---- Google ----
    const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    const SCOPE     = 'https://www.googleapis.com/auth/calendar';
    const API_BASE  = 'https://www.googleapis.com/calendar/v3';

    // ---- Hromadná synchronizácia ----
    const CRON_HOOK  = 'kss_gcal_process_batch';
    const BATCH_SIZE = 25;
    const BATCH_TIME = 20;

    const PAGE_SLUG = 'kss-gcal';

    public static function init(): void {
        add_action( 'kss_event_saved',          [ __CLASS__, 'on_event_saved' ], 20, 1 );
        add_action( 'kss_event_before_delete',  [ __CLASS__, 'on_event_delete' ] );
        add_action( self::CRON_HOOK,            [ __CLASS__, 'process_batch' ] );

        if ( is_admin() ) {
            add_action( 'admin_menu',                  [ __CLASS__, 'add_menu' ], 20 );
            add_action( 'admin_init',                  [ __CLASS__, 'handle_oauth_callback' ] );
            add_action( 'admin_post_kss_gcal_action',  [ __CLASS__, 'handle_action' ] );
            add_action( 'wp_ajax_kss_gcal_status',     [ __CLASS__, 'ajax_status' ] );
        }
    }

    // =======================================================================
    // Stav
    // =======================================================================

    public static function is_enabled(): bool {
        return (bool) get_option( self::OPT_ENABLED, 0 );
    }

    public static function calendar_id(): string {
        return (string) get_option( self::OPT_CALENDAR, '' );
    }

    public static function is_connected(): bool {
        $t = get_option( self::OPT_TOKEN );
        return is_array( $t ) && ! empty( $t['access_token'] );
    }

    /** Synchronizácia beží len ak je zapnutá, prepojená a s vybraným kalendárom. */
    public static function is_active(): bool {
        return self::is_enabled() && self::is_connected() && self::calendar_id() !== '';
    }

    // =======================================================================
    // Hooky podujatí
    // =======================================================================

    public static function on_event_saved( int $event_id ): void {
        if ( ! self::is_active() ) return;
        $r = self::sync_event( $event_id );
        if ( is_wp_error( $r ) ) {
            error_log( sprintf( '[KaSS GCal] Podujatie #%d: %s', $event_id, $r->get_error_message() ) );
        }
    }

    public static function on_event_delete( int $event_id ): void {
        if ( ! self::is_active() ) return;
        $gid = self::get_gcal_id( $event_id );
        if ( $gid ) {
            self::request( 'DELETE', self::event_path( $gid ) );
        }
    }

    // =======================================================================
    // Synchronizácia jedného podujatia
    // =======================================================================

    /**
     * Pošle podujatie do kalendára podľa jeho stavu.
     *
     * @return bool|WP_Error true = odoslané / odstránené, false = nič sa nerobilo
     */
    public static function sync_event( int $event_id, bool $allow_pair = false ) {
        $event = KSS_DB::get_event( $event_id );
        if ( ! $event ) return false;

        $gid = self::get_gcal_id( $event_id );

        // Koncept do kalendára nepatrí.
        if ( $event->status === 'draft' ) {
            if ( $gid ) {
                $r = self::request( 'DELETE', self::event_path( $gid ) );
                if ( is_wp_error( $r ) && self::http_status( $r ) !== 404 && self::http_status( $r ) !== 410 ) {
                    return $r;
                }
                self::set_gcal_id( $event_id, '' );
                return true;
            }
            return false;
        }

        $body = self::build_event( $event );
        if ( ! $body ) {
            return new WP_Error( 'kss_gcal_no_date', 'Podujatiu chýba dátum začiatku.' );
        }

        if ( $gid ) {
            $r = self::request( 'PUT', self::event_path( $gid ), $body );
            if ( ! is_wp_error( $r ) ) return true;
            if ( ! in_array( self::http_status( $r ), [ 404, 410 ], true ) ) return $r;
            // Udalosť v kalendári už nie je – vytvoríme ju znova.
            self::set_gcal_id( $event_id, '' );
        }

        // Zrušené podujatie, ktoré v kalendári nikdy nebolo, tam neposielame.
        if ( $event->status === 'cancelled' ) return false;

        if ( $allow_pair && get_option( self::OPT_PAIR, 0 ) ) {
            $existing = self::find_existing( $body );
            if ( $existing ) {
                $r = self::request( 'PUT', self::event_path( $existing ), $body );
                if ( ! is_wp_error( $r ) ) {
                    self::set_gcal_id( $event_id, $existing );
                    return true;
                }
            }
        }

        $r = self::request( 'POST', '/calendars/' . rawurlencode( self::calendar_id() ) . '/events', $body );
        if ( is_wp_error( $r ) ) return $r;
        if ( ! empty( $r['id'] ) ) self::set_gcal_id( $event_id, (string) $r['id'] );
        return true;
    }

    /**
     * Zostaví udalosť pre Google Calendar API z riadku kss_events.
     */
    public static function build_event( object $event ): ?array {
        if ( empty( $event->date_start ) || $event->date_start === '0000-00-00' ) return null;

        $tz_name = wp_timezone_string();
        if ( ! $tz_name || preg_match( '/^[+-]/', $tz_name ) ) $tz_name = 'Europe/Bratislava';
        try {
            $tz = new DateTimeZone( $tz_name );
        } catch ( Exception $e ) {
            $tz_name = 'Europe/Bratislava';
            $tz      = new DateTimeZone( $tz_name );
        }

        $date_end  = ( ! empty( $event->date_end ) && $event->date_end !== '0000-00-00' ) ? $event->date_end : '';
        $time_end  = ! empty( $event->time_end ) ? $event->time_end : '';
        $multi_day = $date_end && $date_end > $event->date_start;

        $out = [
            'summary'     => wp_strip_all_tags( (string) $event->title ),
            'location'    => self::location( $event ),
            'description' => self::description( $event ),
            'status'      => $event->status === 'cancelled' ? 'cancelled' : 'confirmed',
        ];

        $url = class_exists( 'KSS_CPT' ) ? KSS_CPT::get_event_url( $event ) : home_url( '/' );
        if ( $url ) {
            $out['source'] = [ 'title' => get_bloginfo( 'name' ), 'url' => $url ];
        }

        if ( $multi_day && ! $time_end ) {
            // Viacdňové podujatie bez času konca (napr. výstava) → celodenná udalosť.
            $end = ( new DateTime( $date_end, $tz ) )->modify( '+1 day' );
            $out['start'] = [ 'date' => $event->date_start ];
            $out['end']   = [ 'date' => $end->format( 'Y-m-d' ) ];
            return $out;
        }

        try {
            $start = new DateTime( $event->date_start . ' ' . ( $event->time_start ?: '00:00:00' ), $tz );
            if ( $time_end ) {
                $end = new DateTime( ( $date_end ?: $event->date_start ) . ' ' . $time_end, $tz );
                if ( $end <= $start ) $end = ( clone $start )->modify( '+1 hour' );
            } else {
                $end = ( clone $start )->modify( '+1 hour' );
            }
        } catch ( Exception $e ) {
            return null;
        }

        $out['start'] = [ 'dateTime' => $start->format( 'c' ), 'timeZone' => $tz_name ];
        $out['end']   = [ 'dateTime' => $end->format( 'c' ),   'timeZone' => $tz_name ];
        return $out;
    }

    private static function location( object $event ): string {
        $parts = [];
        if ( ! empty( $event->venue_name ) ) $parts[] = $event->venue_name;
        if ( ! empty( $event->hall_name ) && $event->hall_name !== ( $event->venue_name ?? '' ) ) $parts[] = $event->hall_name;
        if ( ! $parts && ! empty( $event->location_text ) ) $parts[] = $event->location_text;
        return implode( ', ', $parts );
    }

    private static function description( object $event ): string {
        $text = trim( html_entity_decode( wp_strip_all_tags( (string) $event->description ), ENT_QUOTES, 'UTF-8' ) );
        $text = preg_replace( "/\n{3,}/", "\n\n", $text );
        $url  = class_exists( 'KSS_CPT' ) ? KSS_CPT::get_event_url( $event ) : '';
        if ( $url && $url !== home_url( '/' ) ) {
            $text .= ( $text !== '' ? "\n\n" : '' ) . $url;
        }
        return $text;
    }

    /**
     * Nájde v kalendári udalosť s rovnakým názvom a začiatkom (napr. zo starej
     * synchronizácie s rozvrhom WCS), aby sa neposlala druhýkrát.
     */
    private static function find_existing( array $body ): string {
        if ( isset( $body['start']['dateTime'] ) ) {
            $start = new DateTime( $body['start']['dateTime'] );
        } elseif ( isset( $body['start']['date'] ) ) {
            $start = new DateTime( $body['start']['date'] . ' 00:00:00', wp_timezone() );
        } else {
            return '';
        }
        $min = ( clone $start )->modify( '-1 minute' );
        $max = ( clone $start )->modify( '+1 minute' );

        $r = self::request( 'GET', '/calendars/' . rawurlencode( self::calendar_id() ) . '/events?' . http_build_query( [
            'timeMin'      => $min->format( DATE_RFC3339 ),
            'timeMax'      => $max->format( DATE_RFC3339 ),
            'singleEvents' => 'true',
            'maxResults'   => 50,
        ] ) );
        if ( is_wp_error( $r ) || empty( $r['items'] ) ) return '';

        $want = self::norm( $body['summary'] ?? '' );
        foreach ( $r['items'] as $item ) {
            if ( ! empty( $item['recurringEventId'] ) ) continue; // výskyt opakovanej udalosti nepreberáme
            if ( ( $item['status'] ?? '' ) === 'cancelled' ) continue;
            if ( self::norm( $item['summary'] ?? '' ) !== $want ) continue;
            if ( self::is_taken( (string) $item['id'] ) ) continue;
            return (string) $item['id'];
        }
        return '';
    }

    private static function norm( string $s ): string {
        return mb_strtolower( trim( preg_replace( '/\s+/u', ' ', $s ) ) );
    }

    private static function is_taken( string $gid ): bool {
        return (bool) KSS_DB::get_var( 'SELECT id FROM ' . KSS_DB::events() . ' WHERE gcal_event_id = %s LIMIT 1', [ $gid ] );
    }

    // =======================================================================
    // Väzba podujatie ↔ udalosť v kalendári
    // =======================================================================

    public static function get_gcal_id( int $event_id ): string {
        return (string) KSS_DB::get_var( 'SELECT gcal_event_id FROM ' . KSS_DB::events() . ' WHERE id = %d', [ $event_id ] );
    }

    private static function set_gcal_id( int $event_id, string $gid ): void {
        KSS_DB::update( KSS_DB::events(), [ 'gcal_event_id' => $gid !== '' ? $gid : null ], [ 'id' => $event_id ] );
    }

    private static function event_path( string $gid ): string {
        return '/calendars/' . rawurlencode( self::calendar_id() ) . '/events/' . rawurlencode( $gid );
    }

    // =======================================================================
    // Google OAuth + API
    // =======================================================================

    public static function redirect_uri(): string {
        return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
    }

    public static function auth_url(): string {
        return self::AUTH_URL . '?' . http_build_query( [
            'client_id'     => (string) get_option( self::OPT_CLIENT_ID, '' ),
            'redirect_uri'  => self::redirect_uri(),
            'response_type' => 'code',
            'scope'         => self::SCOPE,
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => wp_create_nonce( 'kss_gcal_oauth' ),
        ] );
    }

    private static function access_token() {
        $token = get_option( self::OPT_TOKEN );
        if ( ! is_array( $token ) || empty( $token['access_token'] ) ) {
            return new WP_Error( 'kss_gcal_not_connected', 'Google kalendár nie je prepojený.' );
        }
        $expires = (int) ( $token['created'] ?? 0 ) + (int) ( $token['expires_in'] ?? 0 ) - 300;
        if ( time() < $expires ) return $token['access_token'];

        if ( empty( $token['refresh_token'] ) ) {
            return new WP_Error( 'kss_gcal_no_refresh', 'Chýba obnovovací token. Prepoj Google kalendár znova.' );
        }
        $res = wp_remote_post( self::TOKEN_URL, [
            'timeout' => 15,
            'body'    => [
                'refresh_token' => $token['refresh_token'],
                'client_id'     => (string) get_option( self::OPT_CLIENT_ID, '' ),
                'client_secret' => (string) get_option( self::OPT_CLIENT_SECRET, '' ),
                'grant_type'    => 'refresh_token',
            ],
        ] );
        if ( is_wp_error( $res ) ) return $res;
        $body = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( empty( $body['access_token'] ) ) {
            return new WP_Error( 'kss_gcal_refresh', $body['error_description'] ?? ( $body['error'] ?? 'Token sa nepodarilo obnoviť.' ) );
        }
        $token['access_token'] = $body['access_token'];
        $token['expires_in']   = (int) ( $body['expires_in'] ?? 3600 );
        $token['created']      = time();
        if ( ! empty( $body['refresh_token'] ) ) $token['refresh_token'] = $body['refresh_token'];
        update_option( self::OPT_TOKEN, $token, false );
        return $token['access_token'];
    }

    /** @return array|WP_Error */
    private static function request( string $method, string $path, array $body = [] ) {
        $token = self::access_token();
        if ( is_wp_error( $token ) ) return $token;

        $args = [
            'method'  => $method,
            'timeout' => 20,
            'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ],
        ];
        if ( $body ) $args['body'] = wp_json_encode( $body );

        $res = wp_remote_request( self::API_BASE . $path, $args );
        if ( is_wp_error( $res ) ) return $res;

        $code = (int) wp_remote_retrieve_response_code( $res );
        if ( $code === 204 ) return [];
        $data = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( $code >= 400 ) {
            return new WP_Error( 'kss_gcal_api', $data['error']['message'] ?? sprintf( 'Google API chyba (HTTP %d)', $code ), [ 'status' => $code ] );
        }
        return is_array( $data ) ? $data : [];
    }

    private static function http_status( WP_Error $e ): int {
        $d = $e->get_error_data();
        return is_array( $d ) ? (int) ( $d['status'] ?? 0 ) : 0;
    }

    // =======================================================================
    // Hromadná synchronizácia (WP-Cron dávky)
    // =======================================================================

    public static function start_bulk( bool $include_past ): int {
        $today = current_time( 'Y-m-d' );
        $sql   = 'SELECT id FROM ' . KSS_DB::events() . " WHERE status IN ('active','cancelled')";
        $args  = [];
        if ( ! $include_past ) {
            $sql   .= ' AND COALESCE(NULLIF(date_end, \'0000-00-00\'), date_start) >= %s';
            $args[] = $today;
        }
        $sql .= ' ORDER BY date_start ASC, time_start ASC';
        $ids = array_map( 'intval', array_column( KSS_DB::get_results( $sql, $args ), 'id' ) );

        update_option( self::OPT_JOB, [
            'ids' => $ids, 'total' => count( $ids ), 'success' => 0, 'skipped' => 0, 'errors' => 0, 'started' => time(),
        ], false );
        delete_option( self::OPT_LAST );
        self::schedule( 0 );
        spawn_cron();
        return count( $ids );
    }

    public static function get_job(): ?array {
        $job = get_option( self::OPT_JOB );
        return is_array( $job ) && ! empty( $job['total'] ) ? $job : null;
    }

    public static function cancel_bulk(): void {
        delete_option( self::OPT_JOB );
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    public static function process_batch(): void {
        $job = self::get_job();
        if ( ! $job || empty( $job['ids'] ) || ! self::is_active() ) return;

        if ( get_transient( 'kss_gcal_lock' ) ) { self::schedule( 15 ); return; }
        set_transient( 'kss_gcal_lock', 1, 90 );

        $deadline = time() + self::BATCH_TIME;
        $n = 0;
        while ( ! empty( $job['ids'] ) && $n < self::BATCH_SIZE && time() < $deadline ) {
            wp_cache_delete( self::OPT_JOB, 'options' );
            if ( false === get_option( self::OPT_JOB ) ) { delete_transient( 'kss_gcal_lock' ); return; }

            $id = (int) array_shift( $job['ids'] );
            $r  = self::sync_event( $id, true );
            if ( is_wp_error( $r ) ) {
                $job['errors']++;
                error_log( sprintf( '[KaSS GCal] Hromadne, podujatie #%d: %s', $id, $r->get_error_message() ) );
            } elseif ( $r ) {
                $job['success']++;
            } else {
                $job['skipped']++;
            }
            $n++;
            update_option( self::OPT_JOB, $job, false );
        }
        delete_transient( 'kss_gcal_lock' );

        if ( empty( $job['ids'] ) ) {
            update_option( self::OPT_LAST, [
                'success' => $job['success'], 'skipped' => $job['skipped'], 'errors' => $job['errors'], 'finished' => time(),
            ], false );
            delete_option( self::OPT_JOB );
        } else {
            self::schedule( 1 );
        }
    }

    private static function schedule( int $delay ): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
    }

    // =======================================================================
    // Administrácia: Podujatia → Google kalendár
    // =======================================================================

    public static function add_menu(): void {
        add_submenu_page( 'kss-ticketing', 'Google kalendár', 'Google kalendár', 'manage_options', self::PAGE_SLUG, [ __CLASS__, 'render_page' ] );
    }

    private static function page_url( array $args = [] ): string {
        return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
    }

    public static function handle_oauth_callback(): void {
        if ( ( $_GET['page'] ?? '' ) !== self::PAGE_SLUG || ! isset( $_GET['code'] ) ) return;
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ), 'kss_gcal_oauth' ) ) {
            wp_die( 'Neplatný state parameter. Skús to znova.' );
        }
        $res = wp_remote_post( self::TOKEN_URL, [
            'timeout' => 15,
            'body'    => [
                'code'          => sanitize_text_field( wp_unslash( $_GET['code'] ) ),
                'client_id'     => (string) get_option( self::OPT_CLIENT_ID, '' ),
                'client_secret' => (string) get_option( self::OPT_CLIENT_SECRET, '' ),
                'redirect_uri'  => self::redirect_uri(),
                'grant_type'    => 'authorization_code',
            ],
        ] );
        $body = is_wp_error( $res ) ? [ 'error' => $res->get_error_message() ] : json_decode( wp_remote_retrieve_body( $res ), true );
        if ( empty( $body['access_token'] ) ) {
            wp_safe_redirect( self::page_url( [ 'kss_gcal_msg' => 'oauth_error' ] ) );
            exit;
        }
        $body['created'] = time();
        update_option( self::OPT_TOKEN, $body, false );
        wp_safe_redirect( self::page_url( [ 'kss_gcal_msg' => 'connected' ] ) );
        exit;
    }

    public static function handle_action(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( 'kss_gcal_action' );
        $do  = sanitize_key( $_POST['do'] ?? '' );
        $msg = '';

        switch ( $do ) {
            case 'credentials':
                update_option( self::OPT_CLIENT_ID,     sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) ), false );
                update_option( self::OPT_CLIENT_SECRET, sanitize_text_field( wp_unslash( $_POST['client_secret'] ?? '' ) ), false );
                $msg = 'saved';
                break;

            case 'import':
                // Prevezme prepojenie zo starého doplnku Kalendár sync. Starý doplnok sa nemení.
                $t = get_option( 'wcs_gcal_token' );
                if ( is_array( $t ) && ! empty( $t['refresh_token'] ) ) {
                    update_option( self::OPT_CLIENT_ID,     (string) get_option( 'wcs_gcal_client_id', '' ), false );
                    update_option( self::OPT_CLIENT_SECRET, (string) get_option( 'wcs_gcal_client_secret', '' ), false );
                    update_option( self::OPT_TOKEN,         $t, false );
                    if ( ! self::calendar_id() ) {
                        update_option( self::OPT_CALENDAR, (string) get_option( 'wcs_gcal_calendar_id', '' ), false );
                    }
                    $msg = 'imported';
                } else {
                    $msg = 'import_none';
                }
                break;

            case 'settings':
                update_option( self::OPT_CALENDAR, sanitize_text_field( wp_unslash( $_POST['calendar_id'] ?? '' ) ), false );
                update_option( self::OPT_ENABLED,  empty( $_POST['enabled'] ) ? 0 : 1, false );
                update_option( self::OPT_PAIR,     empty( $_POST['pair'] ) ? 0 : 1, false );
                $msg = 'saved';
                break;

            case 'disconnect':
                delete_option( self::OPT_TOKEN );
                $msg = 'disconnected';
                break;

            case 'bulk':
                if ( self::is_active() ) {
                    self::start_bulk( ! empty( $_POST['include_past'] ) );
                    $msg = 'bulk';
                } else {
                    $msg = 'inactive';
                }
                break;

            case 'cancel':
                self::cancel_bulk();
                $msg = 'cancelled';
                break;
        }

        wp_safe_redirect( self::page_url( [ 'kss_gcal_msg' => $msg ] ) );
        exit;
    }

    public static function ajax_status(): void {
        check_ajax_referer( 'kss_gcal_status' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
        $job = self::get_job();
        if ( $job ) {
            spawn_cron();
            wp_send_json_success( [
                'running' => true,
                'total'   => $job['total'],
                'done'    => $job['total'] - count( $job['ids'] ),
                'success' => $job['success'],
                'skipped' => $job['skipped'],
                'errors'  => $job['errors'],
            ] );
        }
        wp_send_json_success( [ 'running' => false, 'last' => get_option( self::OPT_LAST ) ?: null ] );
    }

    private static function form_open( string $do ): void {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="kss_gcal_action">';
        echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
        wp_nonce_field( 'kss_gcal_action' );
    }

    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $messages = [
            'saved'        => [ 'success', 'Uložené.' ],
            'connected'    => [ 'success', 'Google kalendár je prepojený.' ],
            'imported'     => [ 'success', 'Prepojenie prevzaté z doplnku Kalendár sync.' ],
            'import_none'  => [ 'error',   'Doplnok Kalendár sync nemá uložené prepojenie s Google.' ],
            'oauth_error'  => [ 'error',   'Prepojenie s Google sa nepodarilo. Skontroluj Client ID, Secret a adresu presmerovania.' ],
            'disconnected' => [ 'success', 'Odpojené od Google.' ],
            'bulk'         => [ 'success', 'Hromadná synchronizácia beží na pozadí.' ],
            'inactive'     => [ 'error',   'Synchronizácia nie je zapnutá alebo nie je vybraný kalendár.' ],
            'cancelled'    => [ 'success', 'Hromadná synchronizácia zastavená.' ],
        ];
        $msg = sanitize_key( $_GET['kss_gcal_msg'] ?? '' );

        $connected = self::is_connected();
        $calendars = [];
        $cal_error = '';
        if ( $connected ) {
            $r = self::request( 'GET', '/users/me/calendarList?minAccessRole=writer' );
            if ( is_wp_error( $r ) ) $cal_error = $r->get_error_message();
            else $calendars = $r['items'] ?? [];
        }
        $old_has_token = is_array( get_option( 'wcs_gcal_token' ) ) && ! empty( get_option( 'wcs_gcal_token' )['refresh_token'] );
        $job  = self::get_job();
        $last = get_option( self::OPT_LAST );
        $linked = (int) KSS_DB::get_var( 'SELECT COUNT(*) FROM ' . KSS_DB::events() . " WHERE gcal_event_id IS NOT NULL AND gcal_event_id <> ''" );
        ?>
        <div class="wrap">
            <h1>Google kalendár</h1>
            <p>Podujatia z tohto pluginu sa posielajú do Google kalendára: aktívne ako udalosti, zrušené sa v kalendári zrušia, koncepty sa neposielajú a vymazané podujatie sa z kalendára vymaže.</p>

            <?php if ( isset( $messages[ $msg ] ) ) : ?>
                <div class="notice notice-<?php echo esc_attr( $messages[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $msg ][1] ); ?></p></div>
            <?php endif; ?>

            <h2>1. Prepojenie s Google</h2>
            <?php if ( $connected ) : ?>
                <p><strong style="color:#1a7f37;">✓ Prepojené.</strong></p>
                <?php self::form_open( 'disconnect' ); ?>
                    <?php submit_button( 'Odpojiť', 'secondary', 'submit', false ); ?>
                </form>
            <?php else : ?>
                <?php if ( $old_has_token ) : ?>
                    <p>Doplnok Kalendár sync je s Google prepojený. Jeho prepojenie a kalendár môžeš prevziať jedným klikom (starý doplnok sa tým nezmení).</p>
                    <?php self::form_open( 'import' ); ?>
                        <?php submit_button( 'Prevziať prepojenie z Kalendár sync', 'primary', 'submit', false ); ?>
                    </form>
                    <p style="margin-top:1.5em;">Alebo prepoj nové konto:</p>
                <?php endif; ?>
                <?php self::form_open( 'credentials' ); ?>
                    <table class="form-table">
                        <tr><th><label for="kss_gcal_cid">Client ID</label></th>
                            <td><input id="kss_gcal_cid" class="regular-text" name="client_id" value="<?php echo esc_attr( get_option( self::OPT_CLIENT_ID, '' ) ); ?>"></td></tr>
                        <tr><th><label for="kss_gcal_cs">Client Secret</label></th>
                            <td><input id="kss_gcal_cs" class="regular-text" type="password" name="client_secret" value="<?php echo esc_attr( get_option( self::OPT_CLIENT_SECRET, '' ) ); ?>"></td></tr>
                        <tr><th>Adresa presmerovania</th>
                            <td><code><?php echo esc_html( self::redirect_uri() ); ?></code>
                                <p class="description">Túto adresu treba pridať v Google Cloud Console medzi povolené adresy presmerovania.</p></td></tr>
                    </table>
                    <?php submit_button( 'Uložiť', 'secondary', 'submit', false ); ?>
                </form>
                <?php if ( get_option( self::OPT_CLIENT_ID ) && get_option( self::OPT_CLIENT_SECRET ) ) : ?>
                    <p><a class="button button-primary" href="<?php echo esc_url( self::auth_url() ); ?>">Prepojiť s Google</a></p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ( $connected ) : ?>
                <h2>2. Kalendár a zapnutie</h2>
                <?php if ( $cal_error ) : ?>
                    <div class="notice notice-error inline"><p>Zoznam kalendárov sa nepodarilo načítať: <?php echo esc_html( $cal_error ); ?></p></div>
                <?php endif; ?>
                <?php self::form_open( 'settings' ); ?>
                    <table class="form-table">
                        <tr><th><label for="kss_gcal_cal">Kalendár</label></th>
                            <td><select id="kss_gcal_cal" name="calendar_id">
                                <option value="">— vyber —</option>
                                <?php
                                $found = false;
                                foreach ( $calendars as $c ) :
                                    $found = $found || $c['id'] === self::calendar_id(); ?>
                                    <option value="<?php echo esc_attr( $c['id'] ); ?>" <?php selected( self::calendar_id(), $c['id'] ); ?>><?php echo esc_html( $c['summary'] ?? $c['id'] ); ?></option>
                                <?php endforeach;
                                if ( ! $found && self::calendar_id() ) : ?>
                                    <option value="<?php echo esc_attr( self::calendar_id() ); ?>" selected><?php echo esc_html( self::calendar_id() ); ?></option>
                                <?php endif; ?>
                            </select>
                            <?php $old_cal = (string) get_option( 'wcs_gcal_calendar_id', '' );
                            if ( $old_cal ) : ?>
                                <p class="description">Kalendár sync posiela do: <code><?php echo esc_html( $old_cal ); ?></code></p>
                            <?php endif; ?></td></tr>
                        <tr><th>Synchronizácia</th>
                            <td><label><input type="checkbox" name="enabled" value="1" <?php checked( self::is_enabled() ); ?>> Posielať podujatia do Google kalendára pri ich uložení</label></td></tr>
                        <tr><th>Existujúce udalosti</th>
                            <td><label><input type="checkbox" name="pair" value="1" <?php checked( (bool) get_option( self::OPT_PAIR, 0 ) ); ?>> Pri hromadnej synchronizácii prevziať udalosť, ktorá už v kalendári je s rovnakým názvom a začiatkom</label>
                                <p class="description">Nezdvojí podujatia, ktoré tam poslal Kalendár sync z rozvrhu WCS. Prevzaté udalosti potom upravuje tento plugin.</p></td></tr>
                    </table>
                    <?php submit_button( 'Uložiť nastavenia' ); ?>
                </form>

                <h2>3. Hromadná synchronizácia</h2>
                <p>Pošle naraz aktívne a zrušené podujatia (koncepty nie). S kalendárom je teraz prepojených <strong><?php echo (int) $linked; ?></strong> podujatí.</p>
                <div id="kss-gcal-progress" style="<?php echo $job ? '' : 'display:none;'; ?>max-width:520px;">
                    <div style="background:#e5e5e5;border-radius:4px;height:18px;overflow:hidden;"><div id="kss-gcal-bar" style="background:#2271b1;height:100%;width:0;"></div></div>
                    <p id="kss-gcal-text"></p>
                    <?php self::form_open( 'cancel' ); ?><?php submit_button( 'Zastaviť', 'secondary', 'submit', false ); ?></form>
                </div>
                <div id="kss-gcal-start" style="<?php echo $job ? 'display:none;' : ''; ?>">
                    <?php if ( is_array( $last ) ) : ?>
                        <p>Posledná: <?php echo esc_html( wp_date( 'j. n. Y H:i', (int) $last['finished'] ) ); ?> – odoslané <?php echo (int) $last['success']; ?>, preskočené <?php echo (int) $last['skipped']; ?>, chyby <?php echo (int) $last['errors']; ?>.</p>
                    <?php endif; ?>
                    <?php self::form_open( 'bulk' ); ?>
                        <p><label><input type="checkbox" name="include_past" value="1"> aj minulé podujatia (inak len od dnes)</label></p>
                        <?php submit_button( 'Spustiť hromadnú synchronizáciu', 'primary', 'submit', false, self::is_active() ? [] : [ 'disabled' => 'disabled' ] ); ?>
                    </form>
                </div>
                <script>
                (function(){
                    var box = document.getElementById('kss-gcal-progress');
                    if (!box || box.style.display === 'none') return;
                    var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                    var nonce = <?php echo wp_json_encode( wp_create_nonce( 'kss_gcal_status' ) ); ?>;
                    function tick(){
                        fetch(url + '?action=kss_gcal_status&_ajax_nonce=' + nonce, {credentials:'same-origin'})
                            .then(function(r){ return r.json(); })
                            .then(function(j){
                                var d = j && j.data; if (!d) return;
                                if (d.running) {
                                    document.getElementById('kss-gcal-bar').style.width = (d.total ? Math.round(d.done / d.total * 100) : 0) + '%';
                                    document.getElementById('kss-gcal-text').textContent = d.done + ' / ' + d.total + ' (odoslané ' + d.success + ', preskočené ' + d.skipped + ', chyby ' + d.errors + ')';
                                    setTimeout(tick, 2000);
                                } else {
                                    location.href = <?php echo wp_json_encode( self::page_url() ); ?>;
                                }
                            })
                            .catch(function(){ setTimeout(tick, 5000); });
                    }
                    tick();
                })();
                </script>
            <?php endif; ?>
        </div>
        <?php
    }
}
