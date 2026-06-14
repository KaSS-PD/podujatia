<?php
defined( 'ABSPATH' ) || exit;

class KSS_Reports {

    public static function init(): void {
        add_action( 'admin_post_kss_report_730',  [ __CLASS__, 'handle_730' ] );
        add_action( 'admin_post_kss_report_743',  [ __CLASS__, 'handle_743' ] );
        add_action( 'admin_post_kss_report_746',  [ __CLASS__, 'handle_746' ] );
        add_action( 'admin_post_kss_report_736',  [ __CLASS__, 'handle_736' ] );
        add_action( 'admin_post_kss_export_csv',  [ __CLASS__, 'handle_csv_export' ] );
    }

    public static function page_reports(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        $events = KSS_Event::get_all();
        require KSS_PLUGIN_DIR . 'admin/views/reports/reports.php';
    }

    // -----------------------------------------------------------------------
    // Report 730 – Denný výkaz
    // -----------------------------------------------------------------------

    public static function handle_730(): void {
        check_admin_referer( 'kss_report_730' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $date = sanitize_text_field( $_POST['report_date'] ?? current_time( 'Y-m-d' ) );
        $rows = KSS_DB::get_report_tickets( $date, $date );

        $output_format = sanitize_key( $_POST['output'] ?? 'pdf' );

        $headers = [
            __( 'Dátum', KSS_TEXT_DOMAIN ),
            __( 'Čas', KSS_TEXT_DOMAIN ),
            __( 'Titul', KSS_TEXT_DOMAIN ),
            __( 'Predajca', KSS_TEXT_DOMAIN ),
            __( 'Kanál', KSS_TEXT_DOMAIN ),
            __( 'Platba', KSS_TEXT_DOMAIN ),
            __( 'Cena (€)', KSS_TEXT_DOMAIN ),
            __( 'Zľava', KSS_TEXT_DOMAIN ),
            __( 'Tržba (€)', KSS_TEXT_DOMAIN ),
        ];

        $table_rows = [];
        $total = 0.0;
        foreach ( $rows as $r ) {
            $cashier = $r->cashier_user_id ? get_userdata( (int)$r->cashier_user_id ) : null;
            $table_rows[] = [
                date_i18n( 'd.m.Y', strtotime( $r->date_start ) ),
                substr( $r->time_start, 0, 5 ),
                $r->event_title,
                $cashier ? $cashier->display_name : 'Online',
                $r->channel,
                $r->payment_method,
                number_format( $r->price, 2, ',', ' ' ),
                $r->discount_name ?? '',
                number_format( $r->price, 2, ',', ' ' ),
            ];
            $total += (float)$r->price;
        }

        $totals = [ '', '', __( 'Spolu', KSS_TEXT_DOMAIN ), '', '', '', '', '', number_format( $total, 2, ',', ' ' ) . ' €' ];
        $title  = sprintf( __( 'Uzávierka 730 – Denný výkaz: %s', KSS_TEXT_DOMAIN ), $date );

        self::output( $output_format, $title, $headers, $table_rows, $totals, '730-' . $date );
    }

    // -----------------------------------------------------------------------
    // Report 743 – Uzávierka predaja vstupeniek (period)
    // -----------------------------------------------------------------------

    public static function handle_743(): void {
        check_admin_referer( 'kss_report_743' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $from   = sanitize_text_field( $_POST['date_from'] ?? current_time( 'Y-m-01' ) );
        $to     = sanitize_text_field( $_POST['date_to']   ?? current_time( 'Y-m-d' ) );
        $format = sanitize_key( $_POST['output'] ?? 'pdf' );

        $tickets = KSS_DB::get_report_tickets( $from, $to );

        // Group by event.
        $events = [];
        foreach ( $tickets as $t ) {
            $eid = $t->event_id;
            if ( ! isset( $events[ $eid ] ) ) {
                $events[ $eid ] = [
                    'title'       => $t->event_title,
                    'date'        => $t->date_start,
                    'time'        => $t->time_start,
                    'cash_count'  => 0, 'cash_total'  => 0,
                    'card_count'  => 0, 'card_total'  => 0,
                    'online_count'=> 0, 'online_total'=> 0,
                    'returned'    => 0,
                ];
            }
            $price = (float)$t->price;
            if ( $t->payment_method === 'cash' )   { $events[$eid]['cash_count']++;   $events[$eid]['cash_total']   += $price; }
            if ( $t->payment_method === 'card' )   { $events[$eid]['card_count']++;   $events[$eid]['card_total']   += $price; }
            if ( $t->payment_method === 'online' ) { $events[$eid]['online_count']++; $events[$eid]['online_total'] += $price; }
        }

        $headers = [
            __( 'Dátum a čas', KSS_TEXT_DOMAIN ),
            __( 'Názov akcie', KSS_TEXT_DOMAIN ),
            __( 'Hotov. (diváci)', KSS_TEXT_DOMAIN ),
            __( 'Hotov. (tržba)', KSS_TEXT_DOMAIN ),
            __( 'Karta (diváci)', KSS_TEXT_DOMAIN ),
            __( 'Karta (tržba)', KSS_TEXT_DOMAIN ),
            __( 'Internet (div.)', KSS_TEXT_DOMAIN ),
            __( 'Internet (tržba)', KSS_TEXT_DOMAIN ),
            __( 'Suma (€)', KSS_TEXT_DOMAIN ),
        ];

        $rows   = [];
        $totals_data = array_fill( 0, 9, 0 );
        foreach ( $events as $ev ) {
            $sum = $ev['cash_total'] + $ev['card_total'] + $ev['online_total'];
            $rows[] = [
                date_i18n( 'd.m.Y H:i', strtotime( $ev['date'] . ' ' . $ev['time'] ) ),
                $ev['title'],
                $ev['cash_count'],
                number_format( $ev['cash_total'], 2, ',', ' ' ),
                $ev['card_count'],
                number_format( $ev['card_total'], 2, ',', ' ' ),
                $ev['online_count'],
                number_format( $ev['online_total'], 2, ',', ' ' ),
                number_format( $sum, 2, ',', ' ' ),
            ];
            $totals_data[2] += $ev['cash_count'];
            $totals_data[3] += $ev['cash_total'];
            $totals_data[4] += $ev['card_count'];
            $totals_data[5] += $ev['card_total'];
            $totals_data[6] += $ev['online_count'];
            $totals_data[7] += $ev['online_total'];
            $totals_data[8] += $sum;
        }

        $totals = [
            __( 'SPOLU', KSS_TEXT_DOMAIN ), '',
            $totals_data[2],
            number_format( $totals_data[3], 2, ',', ' ' ) . ' €',
            $totals_data[4],
            number_format( $totals_data[5], 2, ',', ' ' ) . ' €',
            $totals_data[6],
            number_format( $totals_data[7], 2, ',', ' ' ) . ' €',
            number_format( $totals_data[8], 2, ',', ' ' ) . ' €',
        ];

        $title = sprintf( __( 'Uzávierka 743: %s – %s', KSS_TEXT_DOMAIN ), $from, $to );
        self::output( $format, $title, $headers, $rows, $totals, '743-' . $from . '_' . $to );
    }

    // -----------------------------------------------------------------------
    // Report 746 – Vyúčtovanie podujatia
    // -----------------------------------------------------------------------

    public static function handle_746(): void {
        check_admin_referer( 'kss_report_746' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $event_id = (int)( $_POST['event_id'] ?? 0 );
        $format   = sanitize_key( $_POST['output'] ?? 'pdf' );
        $event    = KSS_Event::get( $event_id );
        if ( ! $event ) wp_die( 'Event not found' );

        $tickets = KSS_DB::get_report_tickets( '2000-01-01', '2099-12-31', $event_id );

        $headers = [
            __( 'Kanál', KSS_TEXT_DOMAIN ),
            __( 'Predajca', KSS_TEXT_DOMAIN ),
            __( 'Platba', KSS_TEXT_DOMAIN ),
            __( 'Počet divákov', KSS_TEXT_DOMAIN ),
            __( 'Cena (€)', KSS_TEXT_DOMAIN ),
            __( 'Zľava', KSS_TEXT_DOMAIN ),
            __( 'Tržba (€)', KSS_TEXT_DOMAIN ),
        ];

        $rows  = [];
        $total = 0.0;
        foreach ( $tickets as $t ) {
            $cashier = $t->cashier_user_id ? get_userdata( (int)$t->cashier_user_id ) : null;
            $rows[] = [
                strtoupper( $t->channel ),
                $cashier ? $cashier->display_name : 'Internet',
                $t->payment_method,
                1,
                number_format( $t->price, 2, ',', ' ' ),
                $t->discount_name ?? '',
                number_format( $t->price, 2, ',', ' ' ),
            ];
            $total += (float)$t->price;
        }

        $totals = [ '', '', __( 'SPOLU', KSS_TEXT_DOMAIN ), count( $tickets ), '', '', number_format( $total, 2, ',', ' ' ) . ' €' ];
        $title  = sprintf( __( 'Vyúčtovanie 746: %s', KSS_TEXT_DOMAIN ), $event->title );
        self::output( $format, $title, $headers, $rows, $totals, '746-event-' . $event_id );
    }

    // -----------------------------------------------------------------------
    // Report 736 – Vyúčtovanie dnešného predaja
    // -----------------------------------------------------------------------

    public static function handle_736(): void {
        check_admin_referer( 'kss_report_736' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $today  = current_time( 'Y-m-d' );
        $format = sanitize_key( $_POST['output'] ?? 'pdf' );

        $tickets = KSS_DB::get_report_tickets( $today, $today );

        $headers = [
            __( 'Podujatie', KSS_TEXT_DOMAIN ),
            __( 'Kanál', KSS_TEXT_DOMAIN ),
            __( 'Predajca', KSS_TEXT_DOMAIN ),
            __( 'Platba', KSS_TEXT_DOMAIN ),
            __( 'Počet', KSS_TEXT_DOMAIN ),
            __( 'Cena (€)', KSS_TEXT_DOMAIN ),
            __( 'Zľava', KSS_TEXT_DOMAIN ),
            __( 'Tržba (€)', KSS_TEXT_DOMAIN ),
        ];

        $rows  = [];
        $total = 0.0;
        foreach ( $tickets as $t ) {
            $cashier = $t->cashier_user_id ? get_userdata( (int)$t->cashier_user_id ) : null;
            $rows[] = [
                $t->event_title,
                strtoupper( $t->channel ),
                $cashier ? $cashier->display_name : 'Internet',
                $t->payment_method,
                1,
                number_format( $t->price, 2, ',', ' ' ),
                $t->discount_name ?? '',
                number_format( $t->price, 2, ',', ' ' ),
            ];
            $total += (float)$t->price;
        }

        $totals = [ '', '', '', __( 'SPOLU', KSS_TEXT_DOMAIN ), count( $tickets ), '', '', number_format( $total, 2, ',', ' ' ) . ' €' ];
        $title  = sprintf( __( 'Vyúčtovanie 736 – dnes: %s', KSS_TEXT_DOMAIN ), $today );
        self::output( $format, $title, $headers, $rows, $totals, '736-' . $today );
    }

    // -----------------------------------------------------------------------
    // CSV export (generic re-use)
    // -----------------------------------------------------------------------

    public static function handle_csv_export(): void {
        check_admin_referer( 'kss_export_csv' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $report   = sanitize_key( $_POST['report_type'] ?? '' );
        $filename = 'kss-export-' . $report . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        // Re-route to the appropriate handler which will output CSV.
        $_POST['output'] = 'csv';
        $handler = 'handle_' . $report;
        if ( method_exists( __CLASS__, $handler ) ) {
            self::$handler();
        }
        exit;
    }

    // -----------------------------------------------------------------------
    // Output helper
    // -----------------------------------------------------------------------

    private static function output(
        string $format,
        string $title,
        array  $headers,
        array  $rows,
        array  $totals,
        string $filename_base
    ): void {
        if ( $format === 'csv' ) {
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="' . $filename_base . '.csv"' );
            $fh = fopen( 'php://output', 'w' );
            fprintf( $fh, chr(0xEF) . chr(0xBB) . chr(0xBF) ); // UTF-8 BOM for Excel
            fputcsv( $fh, $headers, ';' );
            foreach ( $rows as $r ) fputcsv( $fh, $r, ';' );
            if ( $totals ) fputcsv( $fh, $totals, ';' );
            fclose( $fh );
            exit;
        }

        // PDF
        $pdf = KSS_PDF::generate_report( $title, $headers, $rows, $totals );
        if ( ! $pdf ) {
            wp_die( esc_html__( 'PDF knižnica nie je nainštalovaná. Skopírujte TCPDF do /libs/tcpdf/', KSS_TEXT_DOMAIN ) );
        }

        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: inline; filename="' . $filename_base . '.pdf"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        echo $pdf;
        exit;
    }
}
