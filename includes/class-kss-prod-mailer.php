<?php
defined( 'ABSPATH' ) || exit;

/**
 * Production module — e-mail notifications (instant + daily digest).
 */
class KSS_Prod_Mailer {

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /** Prefer the frontend /produkcia page; fall back to wp-admin. */
    private static function dashboard_url(): string {
        $page = get_page_by_path( 'produkcia' );
        if ( $page && has_shortcode( (string) $page->post_content, 'kss_produkcia' ) ) {
            return (string) get_permalink( $page );
        }
        return admin_url( 'admin.php?page=kss-produkcia' );
    }

    private static function card_url( int $event_id ): string {
        return add_query_arg( [ 'kss_action' => 'karta', 'event_id' => $event_id ], self::dashboard_url() );
    }

    private static function event_line( object $event ): string {
        return $event->title . ' (' . date_i18n( 'd.m.Y', strtotime( $event->date_start ) ) . ')';
    }

    private static function send( $user, string $subject, string $body ): void {
        if ( ! $user || empty( $user->user_email ) ) return;
        wp_mail(
            $user->user_email,
            '[KaSS Produkcia] ' . $subject,
            $body . "\n\n— KaSS podujatia, modul Produkcia"
        );
    }

    // -----------------------------------------------------------------------
    // Instant notifications
    // -----------------------------------------------------------------------

    /** New asset request → assignee. */
    public static function notify_asset_request( object $asset ): void {
        if ( empty( $asset->assignee_user_id ) ) return;
        $event = KSS_DB::get_event( (int) $asset->event_id );
        if ( ! $event ) return;

        $body = sprintf(
            "Bola ti priradená požiadavka na podklad „%s“ k podujatiu %s.\n%s\nProdukčná karta: %s",
            $asset->title,
            self::event_line( $event ),
            $asset->deadline ? 'Termín: ' . date_i18n( 'd.m.Y', strtotime( $asset->deadline ) ) : 'Bez termínu.',
            self::card_url( (int) $event->id )
        );
        self::send( get_userdata( (int) $asset->assignee_user_id ), 'Nová požiadavka na podklad: ' . $asset->title, $body );
    }

    /** New version uploaded → whole kss_prod team except the uploader. */
    public static function notify_new_version( object $asset, object $version ): void {
        $event = KSS_DB::get_event( (int) $asset->event_id );
        if ( ! $event ) return;

        $uploader = get_userdata( (int) $version->uploaded_by );
        $body = sprintf(
            "%s nahral(a) nový návrh „%s“ (v%d) k podujatiu %s — je pripravený na pripomienkovanie.\nProdukčná karta: %s",
            $uploader ? $uploader->display_name : 'Kolega',
            $asset->title,
            (int) $version->version_no,
            self::event_line( $event ),
            self::card_url( (int) $event->id )
        );

        foreach ( KSS_Prod::get_team() as $user ) {
            if ( (int) $user->ID === (int) $version->uploaded_by ) continue;
            self::send( $user, 'Nový návrh na pripomienkovanie: ' . $asset->title, $body );
        }
    }

    /** New comment → slot assignee, or slot participants; never the author. */
    public static function notify_new_comment( object $event, ?object $asset, int $author_id, string $comment ): void {
        $author = get_userdata( $author_id );

        $recipient_ids = [];
        if ( $asset ) {
            if ( ! empty( $asset->assignee_user_id ) ) {
                $recipient_ids = [ (int) $asset->assignee_user_id ];
            } else {
                $recipient_ids = KSS_Prod::get_asset_participants( (int) $asset->id );
            }
        } else {
            // General event comment → whole team.
            $recipient_ids = array_map( fn( $u ) => (int) $u->ID, KSS_Prod::get_team() );
        }

        $body = sprintf(
            "%s pridal(a) pripomienku %s k podujatiu %s:\n\n%s\n\nProdukčná karta: %s",
            $author ? $author->display_name : 'Kolega',
            $asset ? 'k podkladu „' . $asset->title . '“' : '(všeobecnú)',
            self::event_line( $event ),
            $comment,
            self::card_url( (int) $event->id )
        );

        foreach ( array_unique( $recipient_ids ) as $uid ) {
            if ( $uid === $author_id ) continue;
            self::send( get_userdata( $uid ), 'Nová pripomienka: ' . ( $asset ? $asset->title : $event->title ), $body );
        }
    }

    /** Task assigned → assignee. */
    public static function notify_task_assigned( object $task ): void {
        if ( empty( $task->assignee_user_id ) ) return;
        $event = KSS_DB::get_event( (int) $task->event_id );
        if ( ! $event ) return;

        $body = sprintf(
            "Bola ti priradená úloha „%s“ k podujatiu %s.\n%s\nProdukčná karta: %s",
            $task->title,
            self::event_line( $event ),
            $task->deadline ? 'Termín: ' . date_i18n( 'd.m.Y', strtotime( $task->deadline ) ) : 'Bez termínu.',
            self::card_url( (int) $event->id )
        );
        self::send( get_userdata( (int) $task->assignee_user_id ), 'Nová úloha: ' . $task->title, $body );
    }

    // -----------------------------------------------------------------------
    // Daily digest
    // -----------------------------------------------------------------------

    /** (Re)schedules the daily digest cron at the configured time. */
    public static function maybe_schedule_digest(): void {
        $settings = KSS_Prod::get_settings();

        if ( empty( $settings['digest_enabled'] ) ) {
            wp_clear_scheduled_hook( 'kss_prod_daily_digest' );
            return;
        }

        if ( wp_next_scheduled( 'kss_prod_daily_digest' ) ) return;

        $time  = preg_match( '/^\d{2}:\d{2}$/', (string) $settings['digest_time'] ) ? $settings['digest_time'] : '07:00';
        // First run: today at the configured local time, or tomorrow if already past.
        $local_ts = strtotime( current_time( 'Y-m-d' ) . ' ' . $time ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
        if ( $local_ts <= time() ) {
            $local_ts += DAY_IN_SECONDS;
        }
        wp_schedule_event( $local_ts, 'daily', 'kss_prod_daily_digest' );
    }

    public static function reschedule_digest(): void {
        wp_clear_scheduled_hook( 'kss_prod_daily_digest' );
        self::maybe_schedule_digest();
    }

    /** Per-user summary: tasks due today/tomorrow, everything overdue, overdue waiting slots. */
    public static function send_daily_digest(): void {
        $settings = KSS_Prod::get_settings();
        if ( empty( $settings['digest_enabled'] ) ) return;

        $today    = current_time( 'Y-m-d' );
        $tomorrow = gmdate( 'Y-m-d', strtotime( $today ) + DAY_IN_SECONDS );

        // Only tasks/slots of upcoming non-cancelled events.
        $tasks = KSS_DB::get_results(
            'SELECT t.*, e.title AS event_title, e.date_start FROM ' . KSS_DB::prod_tasks() . ' t
             INNER JOIN ' . KSS_DB::events() . " e ON t.event_id = e.id
             WHERE t.is_done = 0 AND t.deadline IS NOT NULL AND t.deadline <= %s
               AND e.date_start >= %s AND e.status != 'cancelled'
             ORDER BY t.deadline ASC",
            [ $tomorrow, $today ]
        );

        $slots = KSS_DB::get_results(
            'SELECT a.*, e.title AS event_title, e.date_start FROM ' . KSS_DB::prod_assets() . " a
             INNER JOIN " . KSS_DB::events() . " e ON a.event_id = e.id
             WHERE a.status = 'waiting' AND a.deadline IS NOT NULL AND a.deadline < %s
               AND e.date_start >= %s AND e.status != 'cancelled'
             ORDER BY a.deadline ASC",
            [ $today, $today ]
        );

        foreach ( KSS_Prod::get_team() as $user ) {
            $uid   = (int) $user->ID;
            $lines = [];

            foreach ( $tasks as $t ) {
                // Personal tasks for the assignee; unassigned overdue items go to everyone.
                $mine = (int) $t->assignee_user_id === $uid;
                if ( ! $mine && ! ( empty( $t->assignee_user_id ) && $t->deadline < $today ) ) continue;

                $when = $t->deadline < $today
                    ? 'PO TERMÍNE (' . date_i18n( 'd.m.', strtotime( $t->deadline ) ) . ')'
                    : ( $t->deadline === $today ? 'dnes' : 'zajtra' );
                $lines[] = sprintf( '• Úloha: %s — %s [%s]', $t->title, $when, $t->event_title );
            }

            foreach ( $slots as $s ) {
                if ( ! empty( $s->assignee_user_id ) && (int) $s->assignee_user_id !== $uid ) continue;
                $lines[] = sprintf(
                    '• Podklad čaká PO TERMÍNE (%s): %s [%s]',
                    date_i18n( 'd.m.', strtotime( $s->deadline ) ),
                    $s->title,
                    $s->event_title
                );
            }

            if ( ! $lines ) continue;

            $body = "Súhrn produkcie na dnes:\n\n" . implode( "\n", $lines )
                  . "\n\nNástenka: " . self::dashboard_url();
            self::send( $user, 'Denný súhrn produkcie', $body );
        }
    }
}
