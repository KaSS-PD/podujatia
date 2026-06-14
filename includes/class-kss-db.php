<?php
defined( 'ABSPATH' ) || exit;

/**
 * Central database access class.
 * All raw wpdb queries go through here so the rest of the codebase stays clean.
 */
class KSS_DB {

    // -----------------------------------------------------------------------
    // Table name helpers
    // -----------------------------------------------------------------------

    public static function venues(): string           { global $wpdb; return $wpdb->prefix . 'kss_venues'; }
    public static function halls(): string            { global $wpdb; return $wpdb->prefix . 'kss_halls'; }
    public static function seats(): string            { global $wpdb; return $wpdb->prefix . 'kss_seats'; }
    public static function blockings(): string        { global $wpdb; return $wpdb->prefix . 'kss_blockings'; }
    public static function blocking_seats(): string   { global $wpdb; return $wpdb->prefix . 'kss_blocking_seats'; }
    public static function discounts(): string        { global $wpdb; return $wpdb->prefix . 'kss_discounts'; }
    public static function events(): string           { global $wpdb; return $wpdb->prefix . 'kss_events'; }
    public static function event_prices(): string     { global $wpdb; return $wpdb->prefix . 'kss_event_prices'; }
    public static function event_discounts(): string  { global $wpdb; return $wpdb->prefix . 'kss_event_discounts'; }
    public static function orders(): string           { global $wpdb; return $wpdb->prefix . 'kss_orders'; }
    public static function tickets(): string          { global $wpdb; return $wpdb->prefix . 'kss_tickets'; }
    public static function entry_log(): string        { global $wpdb; return $wpdb->prefix . 'kss_entry_log'; }
    public static function prod_tasks(): string          { global $wpdb; return $wpdb->prefix . 'kss_prod_tasks'; }
    public static function prod_assets(): string         { global $wpdb; return $wpdb->prefix . 'kss_prod_assets'; }
    public static function prod_asset_versions(): string { global $wpdb; return $wpdb->prefix . 'kss_prod_asset_versions'; }
    public static function prod_comments(): string       { global $wpdb; return $wpdb->prefix . 'kss_prod_comments'; }

    // -----------------------------------------------------------------------
    // Generic CRUD helpers
    // -----------------------------------------------------------------------

    public static function insert( string $table, array $data ) {
        global $wpdb;
        $result = $wpdb->insert( $table, $data );
        return $result !== false ? $wpdb->insert_id : false;
    }

    public static function update( string $table, array $data, array $where ) {
        global $wpdb;
        return $wpdb->update( $table, $data, $where );
    }

    public static function delete( string $table, array $where ) {
        global $wpdb;
        return $wpdb->delete( $table, $where );
    }

    public static function get_row( string $sql, array $args = [] ): ?object {
        global $wpdb;
        if ( $args ) {
            $sql = $wpdb->prepare( $sql, $args );
        }
        return $wpdb->get_row( $sql ) ?: null;
    }

    public static function get_results( string $sql, array $args = [] ): array {
        global $wpdb;
        if ( $args ) {
            $sql = $wpdb->prepare( $sql, $args );
        }
        return $wpdb->get_results( $sql ) ?: [];
    }

    public static function get_var( string $sql, array $args = [] ): mixed {
        global $wpdb;
        if ( $args ) {
            $sql = $wpdb->prepare( $sql, $args );
        }
        return $wpdb->get_var( $sql );
    }

    // -----------------------------------------------------------------------
    // Venues
    // -----------------------------------------------------------------------

    public static function get_venues(): array {
        return self::get_results( 'SELECT * FROM ' . self::venues() . ' ORDER BY name ASC' );
    }

    public static function get_venue( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::venues() . ' WHERE id = %d', [ $id ] );
    }

    public static function save_venue( array $data, int $id = 0 ) {
        if ( $id ) {
            self::update( self::venues(), $data, [ 'id' => $id ] );
            return $id;
        }
        return self::insert( self::venues(), $data );
    }

    public static function delete_venue( int $id ) {
        return self::delete( self::venues(), [ 'id' => $id ] );
    }

    // -----------------------------------------------------------------------
    // Halls
    // -----------------------------------------------------------------------

    public static function get_halls( int $venue_id = 0 ): array {
        if ( $venue_id ) {
            return self::get_results(
                'SELECT * FROM ' . self::halls() . ' WHERE venue_id = %d ORDER BY name ASC',
                [ $venue_id ]
            );
        }
        return self::get_results( 'SELECT * FROM ' . self::halls() . ' ORDER BY name ASC' );
    }

    public static function get_hall( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::halls() . ' WHERE id = %d', [ $id ] );
    }

    public static function save_hall( array $data, int $id = 0 ) {
        if ( $id ) {
            self::update( self::halls(), $data, [ 'id' => $id ] );
            return $id;
        }
        return self::insert( self::halls(), $data );
    }

    public static function delete_hall( int $id ) {
        return self::delete( self::halls(), [ 'id' => $id ] );
    }

    // -----------------------------------------------------------------------
    // Seats
    // -----------------------------------------------------------------------

    public static function get_seats( int $hall_id ): array {
        return self::get_results(
            'SELECT * FROM ' . self::seats() . ' WHERE hall_id = %d ORDER BY row_order ASC, section ASC, seat_number ASC',
            [ $hall_id ]
        );
    }

    public static function get_seat( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::seats() . ' WHERE id = %d', [ $id ] );
    }

    public static function delete_seats_for_hall( int $hall_id ): void {
        global $wpdb;
        $wpdb->delete( self::seats(), [ 'hall_id' => $hall_id ] );
    }

    public static function bulk_insert_seats( array $seats ): void {
        global $wpdb;
        if ( empty( $seats ) ) return;

        $table  = self::seats();
        $values = [];
        $placeholders = [];

        foreach ( $seats as $s ) {
            $placeholders[] = '(%d,%s,%d,%s,%d,%s,%s,%f,%f,%s,%s,%d,%d,%d)';
            array_push( $values,
                (int)   ( $s['hall_id']        ?? 0 ),
                (string)( $s['section']         ?? '' ),
                (int)   ( $s['row_order']       ?? 0 ),
                (string)( $s['row_label']       ?? '' ),
                (int)   ( $s['seat_number']     ?? 0 ),
                (string)( $s['seat_side']       ?? 'C' ),
                (string)( $s['seat_label']      ?? '' ),
                (float) ( $s['x_pos']           ?? 0 ),
                (float) ( $s['y_pos']           ?? 0 ),
                (string)( $s['level']           ?? 'ground' ),
                (string)( $s['entrance']        ?? '' ),
                (int)   ( $s['price_tier']      ?? 1 ),
                (int)   ( isset( $s['visible_online'] ) ? (int)(bool)$s['visible_online'] : 1 ),
                (int)   ( $s['rotation']        ?? 0 )
            );
        }

        $sql = "INSERT INTO {$table}
            (hall_id,section,row_order,row_label,seat_number,seat_side,seat_label,x_pos,y_pos,level,entrance,price_tier,visible_online,rotation)
            VALUES " . implode( ',', $placeholders );

        $wpdb->query( $wpdb->prepare( $sql, $values ) );
    }

    // -----------------------------------------------------------------------
    // Blockings
    // -----------------------------------------------------------------------

    public static function get_blockings( int $hall_id = 0 ): array {
        if ( $hall_id ) {
            return self::get_results(
                'SELECT * FROM ' . self::blockings() . ' WHERE hall_id = %d ORDER BY name ASC',
                [ $hall_id ]
            );
        }
        return self::get_results( 'SELECT * FROM ' . self::blockings() . ' ORDER BY name ASC' );
    }

    public static function get_blocking( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::blockings() . ' WHERE id = %d', [ $id ] );
    }

    public static function get_blocking_seat_ids( int $blocking_id ): array {
        $rows = self::get_results(
            'SELECT seat_id FROM ' . self::blocking_seats() . ' WHERE blocking_id = %d',
            [ $blocking_id ]
        );
        return array_column( $rows, 'seat_id' );
    }

    /** Returns sorted list of unique price variant numbers (1-4) used in a blocking. */
    public static function get_blocking_variants( int $blocking_id ): array {
        $rows = self::get_results(
            'SELECT DISTINCT variant FROM ' . self::blocking_seats() . ' WHERE blocking_id = %d AND variant > 0 ORDER BY variant ASC',
            [ $blocking_id ]
        );
        return array_map( 'intval', array_column( $rows, 'variant' ) );
    }

    /** Returns [seat_id => variant] map for a blocking. */
    public static function get_blocking_seats_data( int $blocking_id ): array {
        $rows = self::get_results(
            'SELECT seat_id, variant FROM ' . self::blocking_seats() . ' WHERE blocking_id = %d',
            [ $blocking_id ]
        );
        $map = [];
        foreach ( $rows as $row ) {
            $map[ (int)$row->seat_id ] = (int)$row->variant;
        }
        return $map;
    }

    /** Saves [seat_id => variant] map for a blocking (replaces existing rows). */
    public static function save_blocking_seats( int $blocking_id, array $seat_variants ): void {
        global $wpdb;
        $wpdb->delete( self::blocking_seats(), [ 'blocking_id' => $blocking_id ] );
        foreach ( $seat_variants as $seat_id => $variant ) {
            $wpdb->insert( self::blocking_seats(), [
                'blocking_id' => $blocking_id,
                'seat_id'     => (int)$seat_id,
                'variant'     => (int)$variant,
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // Discounts
    // -----------------------------------------------------------------------

    public static function get_discounts( bool $active_only = false ): array {
        $where = $active_only ? ' WHERE active = 1' : '';
        return self::get_results( 'SELECT * FROM ' . self::discounts() . $where . ' ORDER BY sort_order ASC, name ASC' );
    }

    public static function get_discount( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::discounts() . ' WHERE id = %d', [ $id ] );
    }

    public static function get_event_discounts( int $event_id ): array {
        return self::get_results(
            'SELECT * FROM ' . self::discounts() . ' WHERE event_id = %d ORDER BY sort_order ASC, name ASC',
            [ $event_id ]
        );
    }

    public static function save_event_discounts_inline( int $event_id, array $discounts ): void {
        global $wpdb;
        $wpdb->delete( self::discounts(), [ 'event_id' => $event_id ] );
        foreach ( $discounts as $i => $d ) {
            $wpdb->insert( self::discounts(), [
                'event_id'   => $event_id,
                'name'       => sanitize_text_field( $d['name'] ),
                'type'       => in_array( $d['type'], [ 'percent', 'fixed', 'zero' ] ) ? $d['type'] : 'percent',
                'value'      => (float) $d['value'],
                'active'     => 1,
                'sort_order' => $i,
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // Events
    // -----------------------------------------------------------------------

    public static function get_events( array $args = [] ): array {
        global $wpdb;
        $where  = [];
        $params = [];

        if ( ! empty( $args['status'] ) ) {
            $where[]  = 'status = %s';
            $params[] = $args['status'];
        }
        if ( ! empty( $args['is_online'] ) ) {
            $where[]  = 'is_online = 1';
        }
        if ( ! empty( $args['from_date'] ) ) {
            $where[]  = 'date_start >= %s';
            $params[] = $args['from_date'];
        }
        if ( ! empty( $args['to_date'] ) ) {
            $where[]  = 'date_start <= %s';
            $params[] = $args['to_date'];
        }

        $where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
        $sql = "SELECT e.*, v.name AS venue_name, h.name AS hall_name
                FROM " . self::events() . " e
                LEFT JOIN " . self::venues() . " v ON e.venue_id = v.id
                LEFT JOIN " . self::halls()  . " h ON e.hall_id  = h.id
                {$where_sql}
                ORDER BY e.date_start DESC, e.time_start DESC";

        if ( $params ) {
            $sql = $wpdb->prepare( $sql, $params );
        }
        return $wpdb->get_results( $sql ) ?: [];
    }

    public static function get_event( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT e.*, v.name AS venue_name, h.name AS hall_name
             FROM " . self::events() . " e
             LEFT JOIN " . self::venues() . " v ON e.venue_id = v.id
             LEFT JOIN " . self::halls()  . " h ON e.hall_id  = h.id
             WHERE e.id = %d",
            $id
        ) ) ?: null;
    }

    public static function get_child_events( int $parent_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT e.*, v.name AS venue_name, h.name AS hall_name
             FROM " . self::events() . " e
             LEFT JOIN " . self::venues() . " v ON e.venue_id = v.id
             LEFT JOIN " . self::halls()  . " h ON e.hall_id  = h.id
             WHERE e.parent_event_id = %d
             ORDER BY e.date_start ASC, e.time_start ASC",
            $parent_id
        ) ) ?: [];
    }

    public static function save_event( array $data, int $id = 0 ) {
        if ( $id ) {
            self::update( self::events(), $data, [ 'id' => $id ] );
            return $id;
        }
        return self::insert( self::events(), $data );
    }

    public static function get_event_prices( int $event_id ): array {
        return self::get_results(
            'SELECT * FROM ' . self::event_prices() . ' WHERE event_id = %d ORDER BY tier ASC',
            [ $event_id ]
        );
    }

    public static function save_event_prices( int $event_id, array $prices ): void {
        global $wpdb;
        $wpdb->delete( self::event_prices(), [ 'event_id' => $event_id ] );
        foreach ( $prices as $p ) {
            $wpdb->insert( self::event_prices(), [
                'event_id' => $event_id,
                'tier'     => (int) $p['tier'],
                'name'     => sanitize_text_field( $p['name'] ),
                'price'    => (float) $p['price'],
            ] );
        }
    }

    public static function get_event_discount_ids( int $event_id ): array {
        $rows = self::get_results(
            'SELECT discount_id FROM ' . self::event_discounts() . ' WHERE event_id = %d',
            [ $event_id ]
        );
        return array_column( $rows, 'discount_id' );
    }

    public static function save_event_discounts( int $event_id, array $discount_ids ): void {
        global $wpdb;
        $wpdb->delete( self::event_discounts(), [ 'event_id' => $event_id ] );
        foreach ( $discount_ids as $did ) {
            $wpdb->insert( self::event_discounts(), [ 'event_id' => $event_id, 'discount_id' => (int)$did ] );
        }
    }

    // -----------------------------------------------------------------------
    // Orders + Tickets
    // -----------------------------------------------------------------------

    public static function get_order( int $id ): ?object {
        return self::get_row( 'SELECT * FROM ' . self::orders() . ' WHERE id = %d', [ $id ] );
    }

    public static function get_tickets_for_order( int $order_id ): array {
        return self::get_results(
            'SELECT t.*, s.row_label, s.seat_label, s.section
             FROM ' . self::tickets() . ' t
             LEFT JOIN ' . self::seats() . ' s ON t.seat_id = s.id
             WHERE t.order_id = %d',
            [ $order_id ]
        );
    }

    public static function get_ticket_by_hash( string $hash ): ?object {
        return self::get_row(
            'SELECT t.*, o.customer_name, o.customer_phone, e.title AS event_title, e.date_start, e.time_start,
                    v.name AS venue_name, h.name AS hall_name, s.row_label, s.seat_label, s.section
             FROM ' . self::tickets() . ' t
             LEFT JOIN ' . self::orders() . ' o ON t.order_id = o.id
             LEFT JOIN ' . self::events() . ' e ON t.event_id = e.id
             LEFT JOIN ' . self::venues() . ' v ON e.venue_id = v.id
             LEFT JOIN ' . self::halls()  . ' h ON e.hall_id  = h.id
             LEFT JOIN ' . self::seats()  . ' s ON t.seat_id  = s.id
             WHERE t.qr_hash = %s',
            [ $hash ]
        );
    }

    /** Returns count of sold+reserved tickets grouped by seat_id for an event. */
    public static function get_event_seat_statuses( int $event_id ): array {
        return self::get_results(
            "SELECT seat_id, status FROM " . self::tickets() . "
             WHERE event_id = %d AND status IN ('sold','reserved','soft_reserved')",
            [ $event_id ]
        );
    }

    public static function count_sold_tickets( int $event_id ): int {
        return (int) self::get_var(
            "SELECT COUNT(*) FROM " . self::tickets() . " WHERE event_id = %d AND status IN ('sold','reserved')",
            [ $event_id ]
        );
    }

    /** Events enriched with sold/reserved/free counts and min price — for POS list. */
    public static function get_events_with_stats( array $args = [] ): array {
        global $wpdb;
        $tk = self::tickets();
        $ev = self::events();
        $vn = self::venues();
        $hl = self::halls();
        $pr = self::event_prices();

        $where  = [ 'e.status = %s' ];
        $params = [ $args['status'] ?? 'active' ];

        if ( ! empty( $args['show_on_pos'] ) ) { $where[] = 'e.show_on_pos = 1'; }
        if ( ! empty( $args['from_date'] ) )  { $where[] = 'e.date_start >= %s'; $params[] = $args['from_date']; }
        if ( ! empty( $args['to_date'] )   )  { $where[] = 'e.date_start <= %s'; $params[] = $args['to_date'];   }

        $where_sql = 'WHERE ' . implode( ' AND ', $where );

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT e.*, v.name AS venue_name, h.name AS hall_name,
                    COALESCE(s.sold_cnt, 0)     AS sold_count,
                    COALESCE(r.res_cnt,  0)     AS reserved_count,
                    GREATEST(0, e.total_capacity
                        - COALESCE(s.sold_cnt, 0)
                        - COALESCE(r.res_cnt,  0)) AS free_count,
                    MIN(p.price)                AS min_price
             FROM {$ev} e
             LEFT JOIN {$vn} v ON e.venue_id = v.id
             LEFT JOIN {$hl} h ON e.hall_id  = h.id
             LEFT JOIN ( SELECT event_id, COUNT(*) AS sold_cnt FROM {$tk} WHERE status = 'sold'     GROUP BY event_id ) s ON s.event_id = e.id
             LEFT JOIN ( SELECT event_id, COUNT(*) AS res_cnt  FROM {$tk} WHERE status = 'reserved' GROUP BY event_id ) r ON r.event_id = e.id
             LEFT JOIN {$pr} p ON p.event_id = e.id
             {$where_sql}
             GROUP BY e.id
             ORDER BY e.date_start ASC, e.time_start ASC",
            $params
        ) ) ?: [];
    }

    /** Recent orders with ticket counts for POS history views. */
    public static function get_pos_history( string $type = 'all', int $limit = 100 ): array {
        global $wpdb;
        $or = self::orders();
        $tk = self::tickets();
        $ev = self::events();

        $status_filter = match( $type ) {
            'reservations' => "AND o.status = 'reserved'",
            'sales'        => "AND o.status = 'paid'",
            default        => "AND o.status IN ('paid','reserved')",
        };

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT o.*, e.title AS event_title, e.date_start, e.time_start,
                    COUNT(t.id) AS ticket_count,
                    SUM(t.price) AS total_price
             FROM {$or} o
             LEFT JOIN {$ev} e ON o.event_id = e.id
             LEFT JOIN {$tk} t ON t.order_id = o.id
             WHERE o.channel = 'pos' {$status_filter}
             GROUP BY o.id
             ORDER BY o.created_at DESC
             LIMIT %d",
            $limit
        ) ) ?: [];
    }

    // -----------------------------------------------------------------------
    // Reports helpers
    // -----------------------------------------------------------------------

    /** Tickets sold in a date range, joined with order/event/seat/discount data. */
    public static function get_report_tickets( string $date_from, string $date_to, int $event_id = 0 ): array {
        global $wpdb;
        $params = [ $date_from, $date_to ];
        $event_filter = '';
        if ( $event_id ) {
            $event_filter = ' AND t.event_id = %d';
            $params[]     = $event_id;
        }
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT t.*, o.channel, o.payment_method, o.cashier_user_id, o.customer_name,
                    e.title AS event_title, e.date_start, e.time_start,
                    v.name AS venue_name,
                    d.name AS discount_name,
                    s.row_label, s.seat_label, s.section
             FROM " . self::tickets() . " t
             LEFT JOIN " . self::orders()   . " o ON t.order_id = o.id
             LEFT JOIN " . self::events()   . " e ON t.event_id = e.id
             LEFT JOIN " . self::venues()   . " v ON e.venue_id = v.id
             LEFT JOIN " . self::discounts(). " d ON t.discount_id = d.id
             LEFT JOIN " . self::seats()    . " s ON t.seat_id = s.id
             WHERE DATE(o.created_at) BETWEEN %s AND %s
               AND t.status IN ('sold','reserved')
               {$event_filter}
             ORDER BY o.created_at ASC",
            $params
        ) ) ?: [];
    }
}
