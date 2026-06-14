<?php
defined( 'ABSPATH' ) || exit;

class KSS_Blocking {

    public static function get_all( int $hall_id = 0 ): array {
        return KSS_DB::get_blockings( $hall_id );
    }

    public static function get( int $id ): ?object {
        return KSS_DB::get_blocking( $id );
    }

    public static function save( array $data, int $id = 0 ) {
        $fields = [
            'hall_id' => (int) ( $data['hall_id'] ?? 0 ),
            'name'    => sanitize_text_field( $data['name'] ?? '' ),
        ];
        if ( $id ) {
            KSS_DB::update( KSS_DB::blockings(), $fields, [ 'id' => $id ] );
            return $id;
        }
        $fields['created_at'] = current_time( 'mysql' );
        return KSS_DB::insert( KSS_DB::blockings(), $fields );
    }

    public static function delete( int $id ): void {
        KSS_DB::delete( KSS_DB::blocking_seats(), [ 'blocking_id' => $id ] );
        KSS_DB::delete( KSS_DB::blockings(),      [ 'id'          => $id ] );
    }

    public static function get_seat_ids( int $blocking_id ): array {
        return KSS_DB::get_blocking_seat_ids( $blocking_id );
    }

    /** Returns [seat_id => variant] map (0=blocked, 1-4=price variant). */
    public static function get_seats_data( int $blocking_id ): array {
        return KSS_DB::get_blocking_seats_data( $blocking_id );
    }

    /** Saves [seat_id => variant] map for a blocking. */
    public static function save_seats( int $blocking_id, array $seat_variants ): void {
        KSS_DB::save_blocking_seats( $blocking_id, $seat_variants );
    }
}
