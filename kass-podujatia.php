<?php
/**
 * Plugin Name: KaSS podujatia
 * Plugin URI:  https://kss-prievidza.sk
 * Description: Ticketing system for KSS Prievidza (Kultúrno-spoločenské stredisko Prievidza).
 * Version:     1.2.0
 * Author:      KSS Prievidza
 * Text Domain: kss-ticketing
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'KSS_VERSION',     '1.2.0' );
define( 'KSS_PLUGIN_FILE', __FILE__ );
define( 'KSS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'KSS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'KSS_TEXT_DOMAIN', 'kss-ticketing' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------
spl_autoload_register( function ( string $class ): void {
    $map = [
        'KSS_DB'              => 'includes/class-kss-db.php',
        'KSS_Activator'       => 'includes/class-kss-activator.php',
        'KSS_Event'           => 'includes/class-kss-event.php',
        'KSS_Ticket'          => 'includes/class-kss-ticket.php',
        'KSS_Order'           => 'includes/class-kss-order.php',
        'KSS_Seat'            => 'includes/class-kss-seat.php',
        'KSS_Blocking'        => 'includes/class-kss-blocking.php',
        'KSS_PDF'             => 'includes/class-kss-pdf.php',
        'KSS_QR'              => 'includes/class-kss-qr.php',
        'KSS_Payment_Gateway' => 'includes/class-kss-payment-gateway.php',
        'KSS_CPT'             => 'includes/class-kss-cpt.php',
        'KSS_Prod'            => 'includes/class-kss-prod.php',
        'KSS_Prod_Mailer'     => 'includes/class-kss-prod-mailer.php',
        'KSS_Admin'           => 'admin/class-kss-admin.php',
        'KSS_Prod_Admin'      => 'admin/class-kss-prod-admin.php',
        'KSS_POS'             => 'admin/class-kss-pos.php',
        'KSS_Reports'         => 'admin/class-kss-reports.php',
        'KSS_Public'          => 'public/class-kss-public.php',
        'KSS_Checkout'        => 'public/class-kss-checkout.php',
        'KSS_REST'            => 'api/class-kss-rest.php',
        'KSS_GCal'            => 'includes/class-kss-gcal.php',
    ];
    if ( isset( $map[ $class ] ) ) {
        require_once KSS_PLUGIN_DIR . $map[ $class ];
    }
} );

// ---------------------------------------------------------------------------
// Activation / deactivation
// ---------------------------------------------------------------------------
register_activation_hook(   __FILE__, [ 'KSS_Activator', 'activate'   ] );
register_deactivation_hook( __FILE__, [ 'KSS_Activator', 'deactivate' ] );

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------
add_action( 'plugins_loaded', function (): void {
    load_plugin_textdomain( KSS_TEXT_DOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

    KSS_Activator::maybe_upgrade();

    KSS_CPT::init();
    KSS_Admin::init();
    KSS_POS::init();
    KSS_Public::init();
    KSS_REST::init();
    KSS_Reports::init();
    KSS_Prod::init();
    KSS_Prod_Admin::init();
    KSS_GCal::init();

    // WP-Cron: release expired soft-holds every 5 minutes.
    if ( ! wp_next_scheduled( 'kss_release_expired_holds' ) ) {
        wp_schedule_event( time(), 'kss_five_minutes', 'kss_release_expired_holds' );
    }

    // WP-Cron: daily production digest (time configurable in settings).
    KSS_Prod_Mailer::maybe_schedule_digest();
} );

add_filter( 'cron_schedules', function ( array $schedules ): array {
    $schedules['kss_five_minutes'] = [
        'interval' => 300,
        'display'  => __( 'Every 5 Minutes', KSS_TEXT_DOMAIN ),
    ];
    return $schedules;
} );

add_action( 'kss_release_expired_holds', function (): void {
    KSS_Ticket::release_expired_holds();
} );

add_action( 'kss_prod_daily_digest', function (): void {
    KSS_Prod_Mailer::send_daily_digest();
} );
