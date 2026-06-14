<?php
defined( 'ABSPATH' ) || exit;

class KSS_QR {

    /** Generate a unique hash for a ticket. */
    public static function generate_hash( int $order_id, ?int $seat_id ): string {
        return hash( 'sha256', implode( '|', [
            $order_id,
            $seat_id ?? 'U',
            wp_generate_password( 16, false ),
            microtime( true ),
        ] ) );
    }

    /**
     * Render a QR code PNG from a string using phpqrcode library.
     * Returns raw PNG binary or empty string on failure.
     */
    public static function render_png( string $data, int $size = 4 ): string {
        $lib = KSS_PLUGIN_DIR . 'libs/phpqrcode/qrlib.php';
        if ( ! file_exists( $lib ) ) return '';

        require_once $lib;

        ob_start();
        QRcode::png( $data, false, QR_ECLEVEL_M, $size, 2 );
        return ob_get_clean();
    }

    /** Return a data URI (base64) for embedding QR in PDF or HTML. */
    public static function data_uri( string $data, int $size = 4 ): string {
        $png = self::render_png( $data, $size );
        if ( ! $png ) return '';
        return 'data:image/png;base64,' . base64_encode( $png );
    }
}
