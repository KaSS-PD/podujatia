<?php
defined( 'ABSPATH' ) || exit;

/**
 * Production module — data layer.
 * Checklist tasks, asset slots, file versions and comments for event preparation.
 */
class KSS_Prod {

    public static function init(): void {
        add_action( 'kss_event_saved', [ __CLASS__, 'on_event_saved' ], 10, 4 );
    }

    // -----------------------------------------------------------------------
    // Settings
    // -----------------------------------------------------------------------

    public static function default_settings(): array {
        return [
            'checklist_template' => [
                [ 'title' => 'Podklady grafikovi',                       'offset' => 28, 'assignee' => 0 ],
                [ 'title' => 'Návrh plagátu',                            'offset' => 21, 'assignee' => 0 ],
                [ 'title' => 'Finálna grafika',                          'offset' => 16, 'assignee' => 0 ],
                [ 'title' => 'Odoslanie do tlače',                       'offset' => 14, 'assignee' => 0 ],
                [ 'title' => 'Výlep',                                    'offset' => 12, 'assignee' => 0 ],
                [ 'title' => 'Zverejnenie na webe + online propagácia',  'offset' => 10, 'assignee' => 0 ],
            ],
            'slot_template' => [
                [ 'title' => 'Plagát',      'kind' => 'poster', 'type' => 'file' ],
                [ 'title' => 'Náhľad 1:1',  'kind' => 'cover',  'type' => 'file' ],
                [ 'title' => 'Texty',       'kind' => 'other',  'type' => 'text' ],
            ],
            'digest_enabled' => 1,
            'digest_time'    => '07:00',
        ];
    }

    public static function get_settings(): array {
        $saved = get_option( 'kss_prod_settings', [] );
        if ( ! is_array( $saved ) ) $saved = [];
        return array_merge( self::default_settings(), $saved );
    }

    public static function save_settings( array $settings ): void {
        update_option( 'kss_prod_settings', $settings, false );
    }

    /** Users who can work on production (kss_prod capability). */
    public static function get_team(): array {
        $team = [];
        foreach ( get_users( [ 'fields' => 'all' ] ) as $user ) {
            if ( user_can( $user, 'kss_prod' ) ) {
                $team[] = $user;
            }
        }
        return $team;
    }

    // -----------------------------------------------------------------------
    // Event-save hook: generate checklist + slots, flag date changes
    // -----------------------------------------------------------------------

    public static function on_event_saved( int $event_id, bool $is_new, string $old_date, string $new_date ): void {
        if ( $is_new ) {
            self::generate_checklist( $event_id, $new_date );
            self::generate_slots( $event_id );
            return;
        }

        // Date changed on an existing event with a checklist → flag for manual recalc.
        if ( $old_date && $new_date && $old_date !== $new_date && self::count_tasks( $event_id ) > 0 ) {
            update_option( 'kss_prod_date_changed_' . $event_id, $old_date, false );
        }
    }

    public static function get_date_change_flag( int $event_id ): string {
        return (string) get_option( 'kss_prod_date_changed_' . $event_id, '' );
    }

    public static function clear_date_change_flag( int $event_id ): void {
        delete_option( 'kss_prod_date_changed_' . $event_id );
    }

    /** Shift deadlines of unfinished tasks by the day-difference between old and new date. */
    public static function recalc_deadlines( int $event_id ): void {
        $old_date = self::get_date_change_flag( $event_id );
        $event    = KSS_DB::get_event( $event_id );
        if ( ! $old_date || ! $event ) {
            self::clear_date_change_flag( $event_id );
            return;
        }

        $delta_days = (int) round( ( strtotime( $event->date_start ) - strtotime( $old_date ) ) / DAY_IN_SECONDS );
        if ( $delta_days !== 0 ) {
            foreach ( self::get_tasks( $event_id ) as $task ) {
                if ( $task->is_done || ! $task->deadline ) continue;
                KSS_DB::update( KSS_DB::prod_tasks(), [
                    'deadline' => gmdate( 'Y-m-d', strtotime( $task->deadline ) + $delta_days * DAY_IN_SECONDS ),
                ], [ 'id' => (int) $task->id ] );
            }
        }

        self::clear_date_change_flag( $event_id );
    }

    public static function generate_checklist( int $event_id, string $date_start ): void {
        if ( ! $date_start || self::count_tasks( $event_id ) > 0 ) return;

        $event_ts = strtotime( $date_start );
        if ( ! $event_ts ) return;

        $settings = self::get_settings();
        foreach ( $settings['checklist_template'] as $i => $step ) {
            $assignee = (int) ( $step['assignee'] ?? 0 );
            KSS_DB::insert( KSS_DB::prod_tasks(), [
                'event_id'         => $event_id,
                'title'            => $step['title'],
                'deadline'         => gmdate( 'Y-m-d', $event_ts - (int) $step['offset'] * DAY_IN_SECONDS ),
                'assignee_user_id' => $assignee ?: null,
                'sort_order'       => $i,
            ] );
        }
    }

    public static function generate_slots( int $event_id ): void {
        if ( self::count_assets( $event_id ) > 0 ) return;

        $settings = self::get_settings();
        foreach ( $settings['slot_template'] as $i => $slot ) {
            KSS_DB::insert( KSS_DB::prod_assets(), [
                'event_id'   => $event_id,
                'title'      => $slot['title'],
                'asset_kind' => in_array( $slot['kind'] ?? '', [ 'poster', 'cover', 'other' ], true ) ? $slot['kind'] : 'other',
                'type'       => ( $slot['type'] ?? '' ) === 'text' ? 'text' : 'file',
                'sort_order' => $i,
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // Tasks
    // -----------------------------------------------------------------------

    public static function get_tasks( int $event_id ): array {
        return KSS_DB::get_results(
            'SELECT * FROM ' . KSS_DB::prod_tasks() . ' WHERE event_id = %d ORDER BY sort_order ASC, deadline ASC, id ASC',
            [ $event_id ]
        );
    }

    public static function get_task( int $id ): ?object {
        return KSS_DB::get_row( 'SELECT * FROM ' . KSS_DB::prod_tasks() . ' WHERE id = %d', [ $id ] );
    }

    public static function count_tasks( int $event_id ): int {
        return (int) KSS_DB::get_var(
            'SELECT COUNT(*) FROM ' . KSS_DB::prod_tasks() . ' WHERE event_id = %d', [ $event_id ]
        );
    }

    public static function save_task( array $data, int $id = 0 ) {
        if ( $id ) {
            KSS_DB::update( KSS_DB::prod_tasks(), $data, [ 'id' => $id ] );
            return $id;
        }
        return KSS_DB::insert( KSS_DB::prod_tasks(), $data );
    }

    public static function delete_task( int $id ): void {
        KSS_DB::delete( KSS_DB::prod_tasks(), [ 'id' => $id ] );
    }

    public static function set_task_done( int $id, bool $done, int $user_id ): void {
        KSS_DB::update( KSS_DB::prod_tasks(), [
            'is_done' => $done ? 1 : 0,
            'done_at' => $done ? current_time( 'mysql' ) : null,
            'done_by' => $done ? $user_id : null,
        ], [ 'id' => $id ] );
    }

    // -----------------------------------------------------------------------
    // Assets (slots)
    // -----------------------------------------------------------------------

    public static function get_assets( int $event_id ): array {
        return KSS_DB::get_results(
            'SELECT * FROM ' . KSS_DB::prod_assets() . ' WHERE event_id = %d ORDER BY sort_order ASC, id ASC',
            [ $event_id ]
        );
    }

    public static function get_asset( int $id ): ?object {
        return KSS_DB::get_row( 'SELECT * FROM ' . KSS_DB::prod_assets() . ' WHERE id = %d', [ $id ] );
    }

    public static function count_assets( int $event_id ): int {
        return (int) KSS_DB::get_var(
            'SELECT COUNT(*) FROM ' . KSS_DB::prod_assets() . ' WHERE event_id = %d', [ $event_id ]
        );
    }

    public static function save_asset( array $data, int $id = 0 ) {
        if ( $id ) {
            KSS_DB::update( KSS_DB::prod_assets(), $data, [ 'id' => $id ] );
            return $id;
        }
        return KSS_DB::insert( KSS_DB::prod_assets(), $data );
    }

    public static function delete_asset( int $id ): void {
        KSS_DB::delete( KSS_DB::prod_assets(), [ 'id' => $id ] );
        KSS_DB::delete( KSS_DB::prod_asset_versions(), [ 'asset_id' => $id ] );
        KSS_DB::delete( KSS_DB::prod_comments(), [ 'asset_id' => $id ] );
    }

    public static function save_text_content( int $asset_id, string $text ): void {
        KSS_DB::update( KSS_DB::prod_assets(), [
            'text_content'    => $text,
            'text_updated_at' => current_time( 'mysql' ),
        ], [ 'id' => $asset_id ] );
    }

    // -----------------------------------------------------------------------
    // Versions
    // -----------------------------------------------------------------------

    public static function get_versions( int $asset_id ): array {
        return KSS_DB::get_results(
            'SELECT * FROM ' . KSS_DB::prod_asset_versions() . ' WHERE asset_id = %d ORDER BY version_no DESC, id DESC',
            [ $asset_id ]
        );
    }

    public static function get_version( int $id ): ?object {
        return KSS_DB::get_row( 'SELECT * FROM ' . KSS_DB::prod_asset_versions() . ' WHERE id = %d', [ $id ] );
    }

    public static function get_latest_version( int $asset_id ): ?object {
        $versions = self::get_versions( $asset_id );
        return $versions[0] ?? null;
    }

    /** Adds a new version, switches the slot to review and returns the version row. */
    public static function add_version( int $asset_id, int $attachment_id, int $user_id ): ?object {
        $next_no = 1 + (int) KSS_DB::get_var(
            'SELECT MAX(version_no) FROM ' . KSS_DB::prod_asset_versions() . ' WHERE asset_id = %d',
            [ $asset_id ]
        );

        $version_id = KSS_DB::insert( KSS_DB::prod_asset_versions(), [
            'asset_id'      => $asset_id,
            'attachment_id' => $attachment_id,
            'version_no'    => $next_no,
            'uploaded_by'   => $user_id,
        ] );
        if ( ! $version_id ) return null;

        KSS_DB::update( KSS_DB::prod_assets(), [
            'status'           => 'review',
            'final_version_id' => null,
        ], [ 'id' => $asset_id ] );

        return self::get_version( (int) $version_id );
    }

    /** Marks a version as final; syncs poster/cover attachment into the event row. */
    public static function set_final( int $asset_id, int $version_id ): bool {
        $asset   = self::get_asset( $asset_id );
        $version = self::get_version( $version_id );
        if ( ! $asset || ! $version || (int) $version->asset_id !== $asset_id ) return false;

        KSS_DB::update( KSS_DB::prod_assets(), [
            'status'           => 'final',
            'final_version_id' => $version_id,
        ], [ 'id' => $asset_id ] );

        if ( $asset->asset_kind === 'poster' ) {
            KSS_DB::update( KSS_DB::events(), [ 'poster_image_id' => (int) $version->attachment_id ], [ 'id' => (int) $asset->event_id ] );
        } elseif ( $asset->asset_kind === 'cover' ) {
            KSS_DB::update( KSS_DB::events(), [ 'cover_image_id' => (int) $version->attachment_id ], [ 'id' => (int) $asset->event_id ] );
        }

        return true;
    }

    /** Reverts a final slot back to review (event poster/cover fields are left as-is). */
    public static function unset_final( int $asset_id ): void {
        KSS_DB::update( KSS_DB::prod_assets(), [
            'status'           => 'review',
            'final_version_id' => null,
        ], [ 'id' => $asset_id ] );
    }

    // -----------------------------------------------------------------------
    // Comments
    // -----------------------------------------------------------------------

    public static function get_comments( int $event_id ): array {
        return KSS_DB::get_results(
            'SELECT c.*, v.version_no FROM ' . KSS_DB::prod_comments() . ' c
             LEFT JOIN ' . KSS_DB::prod_asset_versions() . ' v ON c.version_id = v.id
             WHERE c.event_id = %d ORDER BY c.created_at ASC, c.id ASC',
            [ $event_id ]
        );
    }

    public static function count_comments( int $event_id ): int {
        return (int) KSS_DB::get_var(
            'SELECT COUNT(*) FROM ' . KSS_DB::prod_comments() . ' WHERE event_id = %d', [ $event_id ]
        );
    }

    public static function add_comment( int $event_id, ?int $asset_id, ?int $version_id, int $user_id, string $comment ) {
        return KSS_DB::insert( KSS_DB::prod_comments(), [
            'event_id'   => $event_id,
            'asset_id'   => $asset_id ?: null,
            'version_id' => $version_id ?: null,
            'user_id'    => $user_id,
            'comment'    => $comment,
        ] );
    }

    /** User ids that took part in a slot (uploaded a version or commented). */
    public static function get_asset_participants( int $asset_id ): array {
        $ids = [];
        foreach ( self::get_versions( $asset_id ) as $v ) {
            if ( $v->uploaded_by ) $ids[] = (int) $v->uploaded_by;
        }
        $rows = KSS_DB::get_results(
            'SELECT DISTINCT user_id FROM ' . KSS_DB::prod_comments() . ' WHERE asset_id = %d',
            [ $asset_id ]
        );
        foreach ( $rows as $r ) {
            $ids[] = (int) $r->user_id;
        }
        return array_values( array_unique( $ids ) );
    }

    // -----------------------------------------------------------------------
    // Dashboard
    // -----------------------------------------------------------------------

    /**
     * Upcoming events (incl. drafts) enriched with production stats.
     * Each row gets: open_tasks, overdue_tasks, soon_tasks, slot counts,
     * overdue_waiting_slots, comments_count and a traffic-light status.
     */
    public static function get_dashboard_events(): array {
        $today = current_time( 'Y-m-d' );
        $soon  = gmdate( 'Y-m-d', strtotime( $today ) + 3 * DAY_IN_SECONDS );

        $events = KSS_DB::get_results(
            'SELECT * FROM ' . KSS_DB::events() . " WHERE date_start >= %s AND status != 'cancelled'
             ORDER BY date_start ASC, time_start ASC",
            [ $today ]
        );

        foreach ( $events as $event ) {
            $tasks  = self::get_tasks( (int) $event->id );
            $assets = self::get_assets( (int) $event->id );

            $event->open_tasks    = 0;
            $event->overdue_tasks = 0;
            $event->soon_tasks    = 0;
            foreach ( $tasks as $t ) {
                if ( $t->is_done ) continue;
                $event->open_tasks++;
                if ( $t->deadline ) {
                    if ( $t->deadline < $today )      $event->overdue_tasks++;
                    elseif ( $t->deadline <= $soon )  $event->soon_tasks++;
                }
            }

            $event->slots_waiting = 0;
            $event->slots_review  = 0;
            $event->slots_final   = 0;
            $event->overdue_waiting_slots = 0;
            $event->soon_slots            = 0;
            foreach ( $assets as $a ) {
                if ( $a->status === 'waiting' )     $event->slots_waiting++;
                elseif ( $a->status === 'review' )  $event->slots_review++;
                else                                $event->slots_final++;

                if ( $a->status !== 'final' && $a->deadline ) {
                    if ( $a->deadline < $today )     $event->overdue_waiting_slots++;
                    elseif ( $a->deadline <= $soon ) $event->soon_slots++;
                }
            }

            $event->comments_count = self::count_comments( (int) $event->id );

            if ( $event->overdue_tasks > 0 || $event->overdue_waiting_slots > 0 ) {
                $event->prod_light = 'red';
            } elseif ( $event->soon_tasks > 0 || $event->soon_slots > 0 ) {
                $event->prod_light = 'orange';
            } else {
                $event->prod_light = 'green';
            }
        }

        return $events;
    }

    // -----------------------------------------------------------------------
    // Cleanup
    // -----------------------------------------------------------------------

    public static function delete_for_event( int $event_id ): void {
        foreach ( self::get_assets( $event_id ) as $asset ) {
            KSS_DB::delete( KSS_DB::prod_asset_versions(), [ 'asset_id' => (int) $asset->id ] );
        }
        KSS_DB::delete( KSS_DB::prod_assets(),   [ 'event_id' => $event_id ] );
        KSS_DB::delete( KSS_DB::prod_tasks(),    [ 'event_id' => $event_id ] );
        KSS_DB::delete( KSS_DB::prod_comments(), [ 'event_id' => $event_id ] );
        self::clear_date_change_flag( $event_id );
    }
}
