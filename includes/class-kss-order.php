<?php
defined( 'ABSPATH' ) || exit;

class KSS_Order {

    /**
     * Create an order with its tickets.
     *
     * $items = [
     *   [ 'seat_id' => int|null, 'price_tier' => int, 'price' => float, 'discount_id' => int|null ],
     *   ...
     * ]
     */
    public static function create(
        int    $event_id,
        string $channel,
        string $payment_method,
        array  $items,
        string $customer_name  = '',
        string $customer_phone = '',
        int    $cashier_id     = 0,
        string $status         = 'paid'
    ) {
        global $wpdb;

        $total = array_sum( array_column( $items, 'price' ) );

        $order_id = KSS_DB::insert( KSS_DB::orders(), [
            'event_id'        => $event_id,
            'channel'         => $channel,
            'customer_name'   => sanitize_text_field( $customer_name ),
            'customer_phone'  => sanitize_text_field( $customer_phone ),
            'payment_method'  => $payment_method,
            'status'          => $status,
            'cashier_user_id' => $cashier_id ?: null,
            'total'           => $total,
            'created_at'      => current_time( 'mysql' ),
        ] );

        if ( ! $order_id ) return false;

        foreach ( $items as $item ) {
            $qr_hash = KSS_QR::generate_hash( $order_id, $item['seat_id'] ?? null );
            KSS_DB::insert( KSS_DB::tickets(), [
                'order_id'    => $order_id,
                'event_id'    => $event_id,
                'seat_id'     => $item['seat_id'] ?? null,
                'price_tier'  => (int)   ( $item['price_tier']  ?? 1 ),
                'price'       => (float) ( $item['price']        ?? 0 ),
                'discount_id' => $item['discount_id'] ?? null,
                'status'      => $status === 'paid' ? 'sold' : 'reserved',
                'qr_hash'     => $qr_hash,
                'created_at'  => current_time( 'mysql' ),
            ] );
        }

        return $order_id;
    }

    public static function cancel( int $order_id ): bool {
        KSS_DB::update( KSS_DB::orders(),  [ 'status' => 'cancelled' ], [ 'id' => $order_id ] );
        KSS_DB::update( KSS_DB::tickets(), [ 'status' => 'cancelled' ], [ 'order_id' => $order_id ] );
        return true;
    }

    public static function refund( int $order_id ): bool {
        KSS_DB::update( KSS_DB::orders(),  [ 'status' => 'refunded' ],  [ 'id' => $order_id ] );
        KSS_DB::update( KSS_DB::tickets(), [ 'status' => 'cancelled' ], [ 'order_id' => $order_id ] );
        return true;
    }

    /** Create a reservation (soft or hard). Returns order_id or false. */
    public static function reserve(
        int    $event_id,
        string $channel,
        array  $items,
        string $customer_name  = '',
        string $customer_phone = '',
        int    $cashier_id     = 0,
        bool   $soft           = false
    ) {
        global $wpdb;

        $total    = array_sum( array_column( $items, 'price' ) );
        $order_id = KSS_DB::insert( KSS_DB::orders(), [
            'event_id'        => $event_id,
            'channel'         => $channel,
            'customer_name'   => sanitize_text_field( $customer_name ),
            'customer_phone'  => sanitize_text_field( $customer_phone ),
            'payment_method'  => 'online',
            'status'          => 'pending',
            'cashier_user_id' => $cashier_id ?: null,
            'total'           => $total,
            'created_at'      => current_time( 'mysql' ),
        ] );

        if ( ! $order_id ) return false;

        $ticket_status = $soft ? 'soft_reserved' : 'reserved';
        $expires_at    = $soft
            ? gmdate( 'Y-m-d H:i:s', time() + 600 ) // 10 minutes
            : null;

        foreach ( $items as $item ) {
            $qr_hash = KSS_QR::generate_hash( $order_id, $item['seat_id'] ?? null );
            KSS_DB::insert( KSS_DB::tickets(), [
                'order_id'               => $order_id,
                'event_id'               => $event_id,
                'seat_id'                => $item['seat_id'] ?? null,
                'price_tier'             => (int)   ( $item['price_tier']  ?? 1 ),
                'price'                  => (float) ( $item['price']        ?? 0 ),
                'discount_id'            => $item['discount_id'] ?? null,
                'status'                 => $ticket_status,
                'qr_hash'                => $qr_hash,
                'soft_reserve_expires_at'=> $expires_at,
                'created_at'             => current_time( 'mysql' ),
            ] );
        }

        return $order_id;
    }

    /** Promote soft_reserved tickets to sold after payment confirmed. */
    public static function confirm_payment( int $order_id, string $payment_method ): bool {
        KSS_DB::update( KSS_DB::orders(), [
            'status'         => 'paid',
            'payment_method' => $payment_method,
        ], [ 'id' => $order_id ] );

        KSS_DB::update( KSS_DB::tickets(), [
            'status'                 => 'sold',
            'soft_reserve_expires_at'=> null,
        ], [ 'order_id' => $order_id ] );

        return true;
    }
}
