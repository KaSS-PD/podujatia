<?php
defined( 'ABSPATH' ) || exit;

class KSS_Ticket {

    public static function get( int $id ): ?object {
        return KSS_DB::get_row( 'SELECT * FROM ' . KSS_DB::tickets() . ' WHERE id = %d', [ $id ] );
    }

    public static function get_by_hash( string $hash ): ?object {
        return KSS_DB::get_ticket_by_hash( $hash );
    }

    /** Cron job: release expired soft_reserved tickets. */
    public static function release_expired_holds(): void {
        global $wpdb;
        $now = current_time( 'mysql' );

        // Find expired holds.
        $expired_order_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT order_id FROM " . KSS_DB::tickets() . "
             WHERE status = 'soft_reserved' AND soft_reserve_expires_at < %s",
            $now
        ) );

        if ( empty( $expired_order_ids ) ) return;

        $in = implode( ',', array_map( 'intval', $expired_order_ids ) );
        $wpdb->query( "UPDATE " . KSS_DB::tickets() . "
                       SET status = 'cancelled', soft_reserve_expires_at = NULL
                       WHERE status = 'soft_reserved' AND soft_reserve_expires_at < '{$now}'" );

        $wpdb->query( "UPDATE " . KSS_DB::orders() . "
                       SET status = 'cancelled'
                       WHERE id IN ({$in}) AND status = 'pending'" );
    }

    /** Validate a QR hash for entry. Logs the scan. Returns result string. */
    public static function validate_entry( string $hash, int $scanner_user_id ): array {
        $ticket = KSS_DB::get_ticket_by_hash( $hash );

        if ( ! $ticket ) {
            KSS_DB::insert( KSS_DB::entry_log(), [
                'ticket_id'          => null,
                'scanned_at'         => current_time( 'mysql' ),
                'result'             => 'invalid',
                'scanned_by_user_id' => $scanner_user_id,
            ] );
            return [ 'result' => 'invalid', 'ticket' => null ];
        }

        if ( $ticket->status === 'used' ) {
            KSS_DB::insert( KSS_DB::entry_log(), [
                'ticket_id'          => $ticket->id,
                'scanned_at'         => current_time( 'mysql' ),
                'result'             => 'already_used',
                'scanned_by_user_id' => $scanner_user_id,
            ] );
            return [ 'result' => 'already_used', 'ticket' => $ticket ];
        }

        if ( ! in_array( $ticket->status, [ 'sold', 'reserved' ] ) ) {
            KSS_DB::insert( KSS_DB::entry_log(), [
                'ticket_id'          => $ticket->id,
                'scanned_at'         => current_time( 'mysql' ),
                'result'             => 'invalid',
                'scanned_by_user_id' => $scanner_user_id,
            ] );
            return [ 'result' => 'invalid', 'ticket' => $ticket ];
        }

        // Mark as used.
        KSS_DB::update( KSS_DB::tickets(), [ 'status' => 'used' ], [ 'id' => $ticket->id ] );
        KSS_DB::insert( KSS_DB::entry_log(), [
            'ticket_id'          => $ticket->id,
            'scanned_at'         => current_time( 'mysql' ),
            'result'             => 'valid',
            'scanned_by_user_id' => $scanner_user_id,
        ] );

        return [ 'result' => 'valid', 'ticket' => $ticket ];
    }
}
