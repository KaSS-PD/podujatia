<?php
defined( 'ABSPATH' ) || exit;

/**
 * PDF generation using TCPDF.
 * Requires libs/tcpdf/ to be present.
 */
class KSS_PDF {

    private static function load_tcpdf(): bool {
        $lib = KSS_PLUGIN_DIR . 'libs/tcpdf/tcpdf.php';
        if ( ! file_exists( $lib ) ) return false;
        if ( ! class_exists( 'TCPDF' ) ) {
            require_once $lib;
        }
        return true;
    }

    /**
     * Generate a PDF for one or more tickets.
     * $tickets: array of ticket objects (with joined event/seat/order data).
     * Returns raw PDF string or false.
     */
    public static function generate_tickets( array $tickets ): string|false {
        if ( ! self::load_tcpdf() ) return false;

        $pdf = new TCPDF( 'P', 'mm', 'A4', true, 'UTF-8' );
        $pdf->SetCreator( 'KaSS podujatia' );
        $pdf->SetAuthor( 'KSS Prievidza' );
        $pdf->SetTitle( __( 'Vstupenka', KSS_TEXT_DOMAIN ) );
        $pdf->setPrintHeader( false );
        $pdf->setPrintFooter( false );
        $pdf->SetMargins( 15, 15, 15 );
        $pdf->SetAutoPageBreak( true, 15 );
        $pdf->SetFont( 'dejavusans', '', 11 );

        foreach ( $tickets as $ticket ) {
            $pdf->AddPage();
            self::render_ticket_page( $pdf, $ticket );
        }

        return $pdf->Output( '', 'S' );
    }

    private static function render_ticket_page( TCPDF $pdf, object $ticket ): void {
        $logo_path = KSS_PLUGIN_DIR . 'assets/images/kss-logo.png';
        if ( file_exists( $logo_path ) ) {
            $pdf->Image( $logo_path, 15, 15, 40 );
        }

        $pdf->SetY( 15 );
        $pdf->SetX( 60 );
        $pdf->SetFont( 'dejavusans', 'B', 18 );
        $pdf->Cell( 0, 10, 'KSS Prievidza', 0, 1, 'L' );

        $pdf->SetFont( 'dejavusans', '', 10 );
        $pdf->SetX( 60 );
        $pdf->Cell( 0, 6, 'Kultúrno-spoločenské stredisko Prievidza', 0, 1, 'L' );

        $pdf->Ln( 10 );
        $pdf->SetFont( 'dejavusans', 'B', 16 );
        $pdf->Cell( 0, 10, $ticket->event_title ?? '', 0, 1, 'C' );

        $pdf->SetFont( 'dejavusans', '', 12 );
        $date_str = '';
        if ( ! empty( $ticket->date_start ) ) {
            $date_str = date_i18n( 'd.m.Y', strtotime( $ticket->date_start ) );
        }
        if ( ! empty( $ticket->time_start ) ) {
            $date_str .= '  ' . substr( $ticket->time_start, 0, 5 );
        }
        $pdf->Cell( 0, 8, $date_str, 0, 1, 'C' );

        $venue_str = trim( ( $ticket->venue_name ?? '' ) . ' / ' . ( $ticket->hall_name ?? '' ), ' /' );
        $pdf->Cell( 0, 8, $venue_str, 0, 1, 'C' );

        $pdf->Ln( 6 );
        $pdf->SetFillColor( 245, 245, 245 );
        $pdf->SetFont( 'dejavusans', 'B', 14 );

        // Seat info.
        $seat_label = '';
        if ( ! empty( $ticket->row_label ) && ! empty( $ticket->seat_label ) ) {
            $seat_label = trim( $ticket->row_label . ' ' . $ticket->seat_label );
        } elseif ( ! empty( $ticket->seat_label ) ) {
            $seat_label = $ticket->seat_label;
        }

        if ( $seat_label ) {
            $pdf->Cell( 0, 10, __( 'Miesto:', KSS_TEXT_DOMAIN ) . '  ' . $seat_label, 1, 1, 'C', true );
        } else {
            $pdf->Cell( 0, 10, __( 'Vstupenka', KSS_TEXT_DOMAIN ), 1, 1, 'C', true );
        }

        $pdf->Ln( 4 );
        $pdf->SetFont( 'dejavusans', '', 12 );

        $price_line = number_format( (float)$ticket->price, 2, ',', ' ' ) . ' €';
        if ( ! empty( $ticket->discount_name ) ) {
            $price_line .= '  (' . $ticket->discount_name . ')';
        }
        $pdf->Cell( 0, 8, __( 'Cena:', KSS_TEXT_DOMAIN ) . '  ' . $price_line, 0, 1, 'C' );

        if ( ! empty( $ticket->customer_name ) ) {
            $pdf->Cell( 0, 8, __( 'Návštevník:', KSS_TEXT_DOMAIN ) . '  ' . $ticket->customer_name, 0, 1, 'C' );
        }

        // QR code — write raw PNG to a temp file for TCPDF.
        $pdf->Ln( 8 );
        $qr_data = $ticket->qr_hash ?? '';
        $qr_png  = KSS_QR::render_png( $qr_data, 5 );
        if ( $qr_png ) {
            $tmp = wp_tempnam( 'kss-qr' ) . '.png';
            file_put_contents( $tmp, $qr_png );
            $pdf->Image( $tmp, 75, null, 60, 60, 'PNG' );
            @unlink( $tmp );
            $pdf->Ln( 65 );
        }

        $pdf->SetFont( 'dejavusans', '', 8 );
        $pdf->Cell( 0, 5, 'ID: ' . ( $ticket->id ?? '' ) . '  |  ' . $qr_data, 0, 1, 'C' );
    }

    // -----------------------------------------------------------------------
    // Report PDFs
    // -----------------------------------------------------------------------

    public static function generate_report( string $title, array $headers, array $rows, array $totals = [] ): string|false {
        if ( ! self::load_tcpdf() ) return false;

        $pdf = new TCPDF( 'L', 'mm', 'A4', true, 'UTF-8' );
        $pdf->SetCreator( 'KaSS podujatia' );
        $pdf->SetAuthor( 'KSS Prievidza' );
        $pdf->SetTitle( $title );
        $pdf->setPrintHeader( false );
        $pdf->setPrintFooter( false );
        $pdf->SetMargins( 10, 10, 10 );
        $pdf->SetAutoPageBreak( true, 10 );
        $pdf->AddPage();

        $pdf->SetFont( 'dejavusans', 'B', 14 );
        $pdf->Cell( 0, 8, $title, 0, 1, 'C' );
        $pdf->SetFont( 'dejavusans', '', 7 );
        $pdf->Cell( 0, 5, 'KSS Prievidza — ' . current_time( 'd.m.Y H:i' ), 0, 1, 'C' );
        $pdf->Ln( 3 );

        $col_w = ( 277 - count( $headers ) ) / count( $headers ); // A4 landscape usable ≈277mm

        // Header row.
        $pdf->SetFont( 'dejavusans', 'B', 7 );
        $pdf->SetFillColor( 220, 220, 220 );
        foreach ( $headers as $h ) {
            $pdf->Cell( $col_w, 6, $h, 1, 0, 'C', true );
        }
        $pdf->Ln();

        // Data rows.
        $pdf->SetFont( 'dejavusans', '', 7 );
        $pdf->SetFillColor( 255, 255, 255 );
        $fill = false;
        foreach ( $rows as $row ) {
            $pdf->SetFillColor( $fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255 );
            foreach ( $row as $cell ) {
                $pdf->Cell( $col_w, 5, (string)$cell, 1, 0, 'L', true );
            }
            $pdf->Ln();
            $fill = ! $fill;
        }

        // Totals row.
        if ( $totals ) {
            $pdf->SetFont( 'dejavusans', 'B', 7 );
            $pdf->SetFillColor( 200, 230, 200 );
            foreach ( $totals as $cell ) {
                $pdf->Cell( $col_w, 6, (string)$cell, 1, 0, 'R', true );
            }
            $pdf->Ln();
        }

        return $pdf->Output( '', 'S' );
    }
}
