<?php
defined( 'ABSPATH' ) || exit;

/**
 * Abstract payment gateway interface.
 * Implement a concrete class (e.g. KSS_ComGate_Gateway) extending this.
 */
abstract class KSS_Payment_Gateway {

    abstract public function get_id(): string;
    abstract public function get_label(): string;

    /**
     * Initiate a payment for a pending order.
     * Returns [ 'redirect_url' => string ] on success, [ 'error' => string ] on failure.
     */
    abstract public function initiate( int $order_id, float $amount, string $currency = 'EUR' ): array;

    /**
     * Handle the gateway callback/webhook.
     * Called from a REST endpoint. Should call KSS_Order::confirm_payment() on success.
     */
    abstract public function handle_callback( array $params ): void;
}

/**
 * Test / placeholder gateway — immediately marks payment as paid.
 * Replace with ComGate or other real gateway implementation.
 */
class KSS_Test_Gateway extends KSS_Payment_Gateway {

    public function get_id(): string    { return 'test'; }
    public function get_label(): string { return __( 'Test platba', KSS_TEXT_DOMAIN ); }

    public function initiate( int $order_id, float $amount, string $currency = 'EUR' ): array {
        // Simulate instant payment success.
        KSS_Order::confirm_payment( $order_id, 'online' );

        $success_url = add_query_arg( [
            'kss_order'   => $order_id,
            'kss_success' => '1',
        ], home_url( '/' ) );

        return [ 'redirect_url' => $success_url ];
    }

    public function handle_callback( array $params ): void {
        // No-op for test gateway.
    }
}

/** Factory — returns active gateway instance. */
class KSS_Payment {

    public static function gateway(): KSS_Payment_Gateway {
        $id = get_option( 'kss_payment_gateway', 'test' );
        return match( $id ) {
            // 'comgate' => new KSS_ComGate_Gateway(),
            default   => new KSS_Test_Gateway(),
        };
    }
}
