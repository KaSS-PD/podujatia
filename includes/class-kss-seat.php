<?php
defined( 'ABSPATH' ) || exit;

class KSS_Seat {

    public static function get_for_hall( int $hall_id ): array {
        return KSS_DB::get_seats( $hall_id );
    }

    /**
     * Returns seats annotated with their booking status for a given event.
     * status: 'free' | 'sold' | 'reserved' | 'soft_reserved' | 'blocked'
     */
    public static function get_for_event( int $event_id ): array {
        $event = KSS_DB::get_event( $event_id );
        if ( ! $event ) return [];

        $seats = KSS_DB::get_seats( (int)$event->hall_id );

        // Map seat_id → status from tickets.
        $statuses = KSS_DB::get_event_seat_statuses( $event_id );
        $status_map = [];
        foreach ( $statuses as $row ) {
            $status_map[ (int)$row->seat_id ] = $row->status;
        }

        // Blocking variants: [seat_id => variant] (0=hidden, 1-4=price override)
        $blocking_variants = [];
        if ( $event->blocking_id ) {
            $blocking_variants = KSS_DB::get_blocking_seats_data( (int)$event->blocking_id );
        }

        $has_blocking = ! empty( $blocking_variants ) || $event->blocking_id;

        $visible = [];
        foreach ( $seats as $seat ) {
            $sid = (int)$seat->id;

            if ( isset( $blocking_variants[ $sid ] ) ) {
                $variant = $blocking_variants[ $sid ];
                if ( $variant === 0 ) {
                    // Variant 0 = Blokované: exclude entirely from POS.
                    continue;
                }
                // Variant 2-4: override price_tier.
                $seat->price_tier = $variant;
            } elseif ( $has_blocking ) {
                // Unassigned seat when blocking is active → default Cena 1.
                $seat->price_tier = 1;
            }

            $seat->booking_status = $status_map[ $sid ] ?? 'free';
            $visible[] = $seat;
        }

        return $visible;
    }

    /** Save full seat layout for a hall (replaces existing). */
    public static function save_layout( int $hall_id, array $seats ): void {
        KSS_DB::delete_seats_for_hall( $hall_id );
        foreach ( $seats as &$s ) {
            $s['hall_id'] = $hall_id;
        }
        KSS_DB::bulk_insert_seats( $seats );

        // Update hall capacity = total non-blocked seats.
        global $wpdb;
        $count = (int)$wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}kss_seats WHERE hall_id = %d",
            $hall_id
        ) );
        $wpdb->update( $wpdb->prefix . 'kss_halls', [ 'capacity' => $count ], [ 'id' => $hall_id ] );
    }

    /** Parse seat rows from uploaded CSV (returns array of seat arrays). */
    public static function parse_csv( string $filepath ): array {
        $seats = [];
        if ( ( $fh = fopen( $filepath, 'r' ) ) === false ) return [];
        $header = fgetcsv( $fh );
        if ( ! $header ) { fclose( $fh ); return []; }
        $header = array_map( 'trim', $header );

        while ( ( $row = fgetcsv( $fh ) ) !== false ) {
            if ( count( $row ) < count( $header ) ) continue;
            $seats[] = array_combine( $header, $row );
        }
        fclose( $fh );
        return $seats;
    }

    /** Export seat layout of a hall as CSV string. */
    public static function export_csv( int $hall_id ): string {
        $seats = KSS_DB::get_seats( $hall_id );
        $cols  = [ 'hall_id','section','row_order','row_label','seat_number','seat_side','seat_label',
                   'x_pos','y_pos','level','entrance','price_tier','visible_online','rotation' ];

        ob_start();
        $fh = fopen( 'php://output', 'w' );
        fputcsv( $fh, $cols );
        foreach ( $seats as $s ) {
            $row = [];
            foreach ( $cols as $c ) {
                $row[] = $s->$c ?? '';
            }
            fputcsv( $fh, $row );
        }
        fclose( $fh );
        return ob_get_clean();
    }
}
