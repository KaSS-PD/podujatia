<?php
defined( 'ABSPATH' ) || exit;

class KSS_Event {

    public static function get_all( array $args = [] ): array {
        return KSS_DB::get_events( $args );
    }

    public static function get( int $id ): ?object {
        return KSS_DB::get_event( $id );
    }

    public static function save( array $post_data, int $id = 0 ) {
        $old_date_start = $id ? (string) KSS_DB::get_var(
            'SELECT date_start FROM ' . KSS_DB::events() . ' WHERE id = %d', [ $id ]
        ) : '';

        $valid_types = [ 'predstavenie', 'vystava', 'ine' ];
        $data = [
            'venue_id'                => (int) ( $post_data['venue_id']   ?? 0 ),
            'hall_id'                 => (int) ( $post_data['hall_id']    ?? 0 ),
            'title'                   => sanitize_text_field( $post_data['title'] ?? '' ),
            'event_type'              => in_array( $post_data['event_type'] ?? '', $valid_types )
                                            ? $post_data['event_type'] : 'predstavenie',
            'date_start'              => sanitize_text_field( $post_data['date_start'] ?? '' ),
            'time_start'              => sanitize_text_field( $post_data['time_start'] ?? '' ),
            'date_end'                => sanitize_text_field( $post_data['date_end'] ?? '' ) ?: null,
            'time_end'                => sanitize_text_field( $post_data['time_end'] ?? '' ) ?: null,
            'cover_image_id'          => (int) ( $post_data['cover_image_id']  ?? 0 ) ?: null,
            'poster_image_id'         => (int) ( $post_data['poster_image_id'] ?? 0 ) ?: null,
            'description'             => wp_kses_post( $post_data['description'] ?? '' ),
            'total_capacity'          => (int) ( $post_data['total_capacity'] ?? 0 ),
            'max_pos'                 => (int) ( $post_data['max_pos']        ?? 0 ),
            'max_online'              => (int) ( $post_data['max_online']     ?? 0 ),
            'is_online'               => isset( $post_data['is_online'] ) ? 1 : 0,
            'show_on_pos'             => isset( $post_data['show_on_pos'] ) ? 1 : 0,
            'is_unnumbered'           => isset( $post_data['is_unnumbered'] ) ? 1 : 0,
            'blocking_id'             => (int) ( $post_data['blocking_id'] ?? 0 ) ?: null,
            'reserve_from'            => sanitize_text_field( $post_data['reserve_from'] ?? '' ) ?: null,
            'block_from_hours'        => (int) ( $post_data['block_from_hours'] ?? 0 ),
            'reservation_validity_days' => (int) ( $post_data['reservation_validity_days'] ?? 3 ),
            'status'                  => in_array( $post_data['status'] ?? '', [ 'draft','active','cancelled' ] )
                                            ? $post_data['status'] : 'draft',
            'parent_event_id'         => (int) ( $post_data['parent_event_id'] ?? 0 ) ?: null,
        ];

        $event_id = KSS_DB::save_event( $data, $id );
        if ( ! $event_id ) return false;

        // Sync WP post (CPT) — includes categories, photo gallery and custom slug.
        KSS_CPT::sync_post( array_merge( $data, [
            'kss_sekcia'    => sanitize_key( $post_data['kss_sekcia'] ?? '' ),
            'kss_top'       => ! empty( $post_data['kss_top'] ),
            'photo_gallery' => sanitize_text_field( $post_data['photo_gallery'] ?? '' ),
            'event_slug'    => sanitize_title( $post_data['event_slug'] ?? '' ),
        ] ), $event_id );

        // Price levels
        $prices = [];
        if ( ! empty( $post_data['prices'] ) && is_array( $post_data['prices'] ) ) {
            foreach ( $post_data['prices'] as $p ) {
                if ( empty( $p['name'] ) ) continue;
                $prices[] = [
                    'tier'  => (int) $p['tier'],
                    'name'  => sanitize_text_field( $p['name'] ),
                    'price' => (float) $p['price'],
                ];
            }
        }
        KSS_DB::save_event_prices( $event_id, $prices );

        // Inline discounts (defined per-event in the edit form)
        $inline_discounts = [];
        if ( ! empty( $post_data['disc_name'] ) && is_array( $post_data['disc_name'] ) ) {
            foreach ( $post_data['disc_name'] as $i => $name ) {
                $name = sanitize_text_field( $name );
                if ( $name === '' ) continue;
                $inline_discounts[] = [
                    'name'  => $name,
                    'type'  => $post_data['disc_type'][ $i ] ?? 'percent',
                    'value' => (float) ( $post_data['disc_value'][ $i ] ?? 0 ),
                ];
            }
        }
        KSS_DB::save_event_discounts_inline( $event_id, $inline_discounts );

        /**
         * Fires after an event is saved.
         *
         * @param int    $event_id
         * @param bool   $is_new         True when the event was just created.
         * @param string $old_date_start Previous date_start ('' for new events).
         * @param string $new_date_start Saved date_start.
         */
        do_action( 'kss_event_saved', (int) $event_id, $id === 0, $old_date_start, $data['date_start'] );

        return $event_id;
    }

    public static function delete( int $id ): bool {
        /** Fires before an event row is deleted (e.g. Google kalendár). */
        do_action( 'kss_event_before_delete', $id );
        KSS_DB::delete( KSS_DB::events(), [ 'id' => $id ] );
        KSS_DB::delete( KSS_DB::event_prices(), [ 'event_id' => $id ] );
        KSS_DB::delete( KSS_DB::event_discounts(), [ 'event_id' => $id ] );
        KSS_DB::delete( KSS_DB::discounts(), [ 'event_id' => $id ] );
        KSS_Prod::delete_for_event( $id );
        return true;
    }

    public static function duplicate( int $source_id ) {
        $event = KSS_DB::get_event( $source_id );
        if ( ! $event ) return false;

        $data = (array) $event;
        unset( $data['id'], $data['created_at'], $data['venue_name'], $data['hall_name'], $data['gcal_event_id'] );
        $data['title']  = $data['title'] . ' (kópia)';
        $data['status'] = 'draft';

        $new_id = KSS_DB::save_event( $data, 0 );
        if ( ! $new_id ) return false;

        // Copy price levels.
        $prices = KSS_DB::get_event_prices( $source_id );
        KSS_DB::save_event_prices( $new_id, array_map( function( $p ) { return (array) $p; }, $prices ) );

        // Copy inline discounts.
        $discounts = KSS_DB::get_event_discounts( $source_id );
        KSS_DB::save_event_discounts_inline( $new_id, array_map( function( $d ) {
            return [ 'name' => $d->name, 'type' => $d->type, 'value' => $d->value ];
        }, $discounts ) );

        return $new_id;
    }

    public static function get_prices( int $event_id ): array {
        return KSS_DB::get_event_prices( $event_id );
    }

    public static function get_discount_ids( int $event_id ): array {
        return KSS_DB::get_event_discount_ids( $event_id );
    }

    /** Returns true if online sales are currently open for this event. */
    public static function is_online_open( object $event ): bool {
        if ( ! $event->is_online ) return false;

        $now = current_time( 'timestamp' );

        if ( $event->reserve_from ) {
            $opens = strtotime( $event->reserve_from );
            if ( $now < $opens ) return false;
        }

        if ( $event->block_from_hours > 0 ) {
            $event_ts = strtotime( $event->date_start . ' ' . $event->time_start );
            $closes   = $event_ts - $event->block_from_hours * 3600;
            if ( $now >= $closes ) return false;
        }

        return true;
    }

    public static function available_online( object $event ): int {
        $sold = KSS_DB::count_sold_tickets( (int)$event->id );
        return max( 0, (int)$event->max_online - $sold );
    }
}
