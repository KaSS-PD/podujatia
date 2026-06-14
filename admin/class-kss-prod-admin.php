<?php
defined( 'ABSPATH' ) || exit;

/**
 * Production module — admin pages, form handlers and AJAX.
 */
class KSS_Prod_Admin {

    public static function init(): void {
        add_action( 'admin_menu',            [ __CLASS__, 'register_menu' ], 20 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );

        add_action( 'admin_post_kss_prod_save_task',        [ __CLASS__, 'handle_save_task' ] );
        add_action( 'admin_post_kss_prod_delete_task',      [ __CLASS__, 'handle_delete_task' ] );
        add_action( 'admin_post_kss_prod_save_asset',       [ __CLASS__, 'handle_save_asset' ] );
        add_action( 'admin_post_kss_prod_delete_asset',     [ __CLASS__, 'handle_delete_asset' ] );
        add_action( 'admin_post_kss_prod_save_text',        [ __CLASS__, 'handle_save_text' ] );
        add_action( 'admin_post_kss_prod_save_link',        [ __CLASS__, 'handle_save_link' ] );
        add_action( 'admin_post_kss_prod_set_final',        [ __CLASS__, 'handle_set_final' ] );
        add_action( 'admin_post_kss_prod_unset_final',      [ __CLASS__, 'handle_unset_final' ] );
        add_action( 'admin_post_kss_prod_add_comment',      [ __CLASS__, 'handle_add_comment' ] );
        add_action( 'admin_post_kss_prod_recalc_deadlines', [ __CLASS__, 'handle_recalc_deadlines' ] );
        add_action( 'admin_post_kss_prod_save_settings',    [ __CLASS__, 'handle_save_settings' ] );

        add_action( 'wp_ajax_kss_prod_toggle_task',    [ __CLASS__, 'ajax_toggle_task' ] );
        add_action( 'wp_ajax_kss_prod_upload_version', [ __CLASS__, 'ajax_upload_version' ] );
        add_action( 'wp_ajax_kss_prod_add_version',    [ __CLASS__, 'ajax_add_version' ] );
    }

    // -----------------------------------------------------------------------
    // Menu + assets
    // -----------------------------------------------------------------------

    public static function register_menu(): void {
        add_submenu_page(
            'kss-ticketing',
            __( 'Produkcia', KSS_TEXT_DOMAIN ),
            __( 'Produkcia', KSS_TEXT_DOMAIN ),
            'kss_prod',
            'kss-produkcia',
            [ __CLASS__, 'page_produkcia' ]
        );
    }

    public static function enqueue_scripts( string $hook ): void {
        $page = sanitize_key( $_GET['page'] ?? '' );
        if ( $page !== 'kss-produkcia' ) return;

        wp_enqueue_media();
        wp_enqueue_style( 'kss-prod', KSS_PLUGIN_URL . 'assets/css/prod.css', [], KSS_VERSION );
        wp_enqueue_script( 'kss-prod', KSS_PLUGIN_URL . 'assets/js/prod.js', [ 'jquery' ], KSS_VERSION, true );
        wp_localize_script( 'kss-prod', 'KSS_Prod', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'kss_prod' ),
            'i18n'     => [
                'upload_error'   => __( 'Nahrávanie zlyhalo.', KSS_TEXT_DOMAIN ),
                'uploading'      => __( 'Nahrávam…', KSS_TEXT_DOMAIN ),
                'choose_file'    => __( 'Vybrať súbor', KSS_TEXT_DOMAIN ),
                'use_file'       => __( 'Použiť ako novú verziu', KSS_TEXT_DOMAIN ),
                'confirm_delete' => __( 'Naozaj vymazať?', KSS_TEXT_DOMAIN ),
            ],
        ] );
    }

    // -----------------------------------------------------------------------
    // Pages
    // -----------------------------------------------------------------------

    public static function page_produkcia(): void {
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $action = sanitize_key( $_GET['kss_action'] ?? 'dashboard' );

        if ( $action === 'karta' ) {
            $event_id = (int) ( $_GET['event_id'] ?? 0 );
            $event    = $event_id ? KSS_DB::get_event( $event_id ) : null;
            if ( ! $event ) {
                wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
                exit;
            }
            $tasks        = KSS_Prod::get_tasks( $event_id );
            $assets       = KSS_Prod::get_assets( $event_id );
            $comments     = KSS_Prod::get_comments( $event_id );
            $team         = KSS_Prod::get_team();
            $date_changed = KSS_Prod::get_date_change_flag( $event_id );
            require KSS_PLUGIN_DIR . 'admin/views/produkcia/karta.php';
        } elseif ( $action === 'nastavenia' ) {
            if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
            $settings = KSS_Prod::get_settings();
            $team     = KSS_Prod::get_team();
            require KSS_PLUGIN_DIR . 'admin/views/produkcia/nastavenia.php';
        } else {
            $events = KSS_Prod::get_dashboard_events();
            require KSS_PLUGIN_DIR . 'admin/views/produkcia/dashboard.php';
        }
    }

    private static function redirect_to_card( int $event_id, string $flag = 'kss_saved' ): void {
        // Forms on the frontend /produkcia page post their own return URL.
        $redirect = wp_validate_redirect( wp_unslash( $_POST['kss_redirect'] ?? '' ), '' );
        if ( $redirect ) {
            wp_redirect( add_query_arg( [ $flag => 1 ], remove_query_arg( [ 'kss_saved', 'kss_deleted' ], $redirect ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=kss-produkcia&kss_action=karta&event_id=' . $event_id . '&' . $flag . '=1' ) );
        }
        exit;
    }

    // -----------------------------------------------------------------------
    // Frontend shortcode: [kss_produkcia]
    // -----------------------------------------------------------------------

    public static function shortcode_produkcia(): string {
        if ( ! is_user_logged_in() ) {
            return '<div class="kss-prod-front kss-prod-front-login"><p>'
                . esc_html__( 'Pre prístup k produkcii sa prihláste.', KSS_TEXT_DOMAIN )
                . '</p><p><a class="kss-prod-btn" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">'
                . esc_html__( 'Prihlásiť sa', KSS_TEXT_DOMAIN ) . '</a></p></div>';
        }
        if ( ! current_user_can( 'kss_prod' ) ) {
            return '<div class="kss-prod-front kss-prod-front-login"><p>'
                . esc_html__( 'Nemáte oprávnenie na prístup k produkcii.', KSS_TEXT_DOMAIN ) . '</p></div>';
        }

        $action = sanitize_key( $_GET['kss_action'] ?? 'dashboard' );

        ob_start();
        echo '<div class="kss-prod-front">';

        if ( $action === 'karta' ) {
            $event_id = (int) ( $_GET['event_id'] ?? 0 );
            $event    = $event_id ? KSS_DB::get_event( $event_id ) : null;
            if ( $event ) {
                $tasks        = KSS_Prod::get_tasks( $event_id );
                $assets       = KSS_Prod::get_assets( $event_id );
                $comments     = KSS_Prod::get_comments( $event_id );
                $team         = KSS_Prod::get_team();
                $date_changed = KSS_Prod::get_date_change_flag( $event_id );
                require KSS_PLUGIN_DIR . 'admin/views/produkcia/karta.php';
            } else {
                echo '<p>' . esc_html__( 'Podujatie sa nenašlo.', KSS_TEXT_DOMAIN ) . '</p>';
            }
        } else {
            $events = KSS_Prod::get_dashboard_events();
            require KSS_PLUGIN_DIR . 'admin/views/produkcia/dashboard.php';
        }

        echo '</div>';
        return ob_get_clean();
    }

    /** Base URL of the production UI — frontend page when rendered there, wp-admin otherwise. */
    public static function base_url(): string {
        if ( ! is_admin() ) {
            $permalink = get_permalink();
            if ( $permalink ) return $permalink;
        }
        return admin_url( 'admin.php?page=kss-produkcia' );
    }

    // -----------------------------------------------------------------------
    // Tasks
    // -----------------------------------------------------------------------

    public static function handle_save_task(): void {
        check_admin_referer( 'kss_prod_save_task' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $id       = (int) ( $_POST['task_id'] ?? 0 );
        $event_id = (int) ( $_POST['event_id'] ?? 0 );
        $assignee = (int) ( $_POST['assignee_user_id'] ?? 0 );

        $old_assignee = 0;
        if ( $id ) {
            $old = KSS_Prod::get_task( $id );
            $old_assignee = $old ? (int) $old->assignee_user_id : 0;
        }

        $data = [
            'event_id'         => $event_id,
            'title'            => sanitize_text_field( $_POST['title'] ?? '' ),
            'deadline'         => sanitize_text_field( $_POST['deadline'] ?? '' ) ?: null,
            'assignee_user_id' => $assignee ?: null,
            'sort_order'       => (int) ( $_POST['sort_order'] ?? 0 ),
        ];
        if ( $data['title'] === '' || ! $event_id ) {
            self::redirect_to_card( $event_id );
        }

        $task_id = KSS_Prod::save_task( $data, $id );

        // Notify newly assigned user.
        if ( $assignee && $assignee !== $old_assignee && $task_id ) {
            $task = KSS_Prod::get_task( (int) $task_id );
            if ( $task ) KSS_Prod_Mailer::notify_task_assigned( $task );
        }

        self::redirect_to_card( $event_id );
    }

    public static function handle_delete_task(): void {
        check_admin_referer( 'kss_prod_delete_task' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $task = KSS_Prod::get_task( (int) ( $_POST['task_id'] ?? 0 ) );
        if ( $task ) {
            KSS_Prod::delete_task( (int) $task->id );
            self::redirect_to_card( (int) $task->event_id, 'kss_deleted' );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    public static function ajax_toggle_task(): void {
        check_ajax_referer( 'kss_prod', 'nonce' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_send_json_error();

        $task_id = (int) ( $_POST['task_id'] ?? 0 );
        $done    = ! empty( $_POST['done'] );
        $task    = KSS_Prod::get_task( $task_id );
        if ( ! $task ) wp_send_json_error();

        KSS_Prod::set_task_done( $task_id, $done, get_current_user_id() );
        wp_send_json_success( [ 'done' => $done ] );
    }

    public static function handle_recalc_deadlines(): void {
        check_admin_referer( 'kss_prod_recalc_deadlines' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $event_id = (int) ( $_POST['event_id'] ?? 0 );
        KSS_Prod::recalc_deadlines( $event_id );
        self::redirect_to_card( $event_id );
    }

    // -----------------------------------------------------------------------
    // Assets (slots)
    // -----------------------------------------------------------------------

    public static function handle_save_asset(): void {
        check_admin_referer( 'kss_prod_save_asset' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $id       = (int) ( $_POST['asset_id'] ?? 0 );
        $event_id = (int) ( $_POST['event_id'] ?? 0 );
        $assignee = (int) ( $_POST['assignee_user_id'] ?? 0 );

        $old_assignee = 0;
        if ( $id ) {
            $old = KSS_Prod::get_asset( $id );
            $old_assignee = $old ? (int) $old->assignee_user_id : 0;
        }

        $data = [
            'event_id'         => $event_id,
            'title'            => sanitize_text_field( $_POST['title'] ?? '' ),
            'asset_kind'       => in_array( $_POST['asset_kind'] ?? '', [ 'poster', 'cover', 'other' ], true )
                                    ? $_POST['asset_kind'] : 'other',
            'type'             => ( $_POST['type'] ?? '' ) === 'text' ? 'text' : 'file',
            'assignee_user_id' => $assignee ?: null,
            'deadline'         => sanitize_text_field( $_POST['deadline'] ?? '' ) ?: null,
            'sort_order'       => (int) ( $_POST['sort_order'] ?? 0 ),
        ];
        if ( $data['title'] === '' || ! $event_id ) {
            self::redirect_to_card( $event_id );
        }

        $asset_id = KSS_Prod::save_asset( $data, $id );

        // New request with an assignee → notification.
        if ( $assignee && $assignee !== $old_assignee && $asset_id ) {
            $asset = KSS_Prod::get_asset( (int) $asset_id );
            if ( $asset ) KSS_Prod_Mailer::notify_asset_request( $asset );
        }

        self::redirect_to_card( $event_id );
    }

    public static function handle_delete_asset(): void {
        check_admin_referer( 'kss_prod_delete_asset' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $asset = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        if ( $asset ) {
            KSS_Prod::delete_asset( (int) $asset->id );
            self::redirect_to_card( (int) $asset->event_id, 'kss_deleted' );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    public static function handle_save_text(): void {
        check_admin_referer( 'kss_prod_save_text' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $asset = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        if ( $asset && $asset->type === 'text' ) {
            KSS_Prod::save_text_content( (int) $asset->id, sanitize_textarea_field( $_POST['text_content'] ?? '' ) );
            self::redirect_to_card( (int) $asset->event_id );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    public static function handle_save_link(): void {
        check_admin_referer( 'kss_prod_save_link' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $asset = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        if ( $asset ) {
            KSS_Prod::save_asset( [
                'external_url' => esc_url_raw( $_POST['external_url'] ?? '' ) ?: null,
            ], (int) $asset->id );
            self::redirect_to_card( (int) $asset->event_id );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    public static function handle_set_final(): void {
        check_admin_referer( 'kss_prod_set_final' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $asset_id   = (int) ( $_POST['asset_id'] ?? 0 );
        $version_id = (int) ( $_POST['version_id'] ?? 0 );
        $asset      = KSS_Prod::get_asset( $asset_id );
        if ( $asset ) {
            KSS_Prod::set_final( $asset_id, $version_id );
            self::redirect_to_card( (int) $asset->event_id );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    public static function handle_unset_final(): void {
        check_admin_referer( 'kss_prod_unset_final' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $asset = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        if ( $asset ) {
            KSS_Prod::unset_final( (int) $asset->id );
            self::redirect_to_card( (int) $asset->event_id );
        }
        wp_redirect( admin_url( 'admin.php?page=kss-produkcia' ) );
        exit;
    }

    // -----------------------------------------------------------------------
    // Versions (upload)
    // -----------------------------------------------------------------------

    /** Drag & drop / file-input upload → media library → new version. */
    public static function ajax_upload_version(): void {
        check_ajax_referer( 'kss_prod', 'nonce' );
        if ( ! current_user_can( 'kss_prod' ) || ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ] );
        }

        $asset = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        if ( ! $asset || $asset->type !== 'file' || empty( $_FILES['file'] ) ) {
            wp_send_json_error( [ 'message' => __( 'Neplatná požiadavka.', KSS_TEXT_DOMAIN ) ] );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload( 'file', 0 );
        if ( is_wp_error( $attachment_id ) ) {
            wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
        }

        self::create_version_and_notify( $asset, (int) $attachment_id );
    }

    /** New version from an existing media library attachment. */
    public static function ajax_add_version(): void {
        check_ajax_referer( 'kss_prod', 'nonce' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_send_json_error( [ 'message' => 'Unauthorized' ] );

        $asset         = KSS_Prod::get_asset( (int) ( $_POST['asset_id'] ?? 0 ) );
        $attachment_id = (int) ( $_POST['attachment_id'] ?? 0 );
        if ( ! $asset || $asset->type !== 'file' || ! $attachment_id || get_post_type( $attachment_id ) !== 'attachment' ) {
            wp_send_json_error( [ 'message' => __( 'Neplatná požiadavka.', KSS_TEXT_DOMAIN ) ] );
        }

        self::create_version_and_notify( $asset, $attachment_id );
    }

    private static function create_version_and_notify( object $asset, int $attachment_id ): void {
        $version = KSS_Prod::add_version( (int) $asset->id, $attachment_id, get_current_user_id() );
        if ( ! $version ) {
            wp_send_json_error( [ 'message' => __( 'Uloženie verzie zlyhalo.', KSS_TEXT_DOMAIN ) ] );
        }

        KSS_Prod_Mailer::notify_new_version( $asset, $version );

        wp_send_json_success( [
            'version_id' => (int) $version->id,
            'version_no' => (int) $version->version_no,
        ] );
    }

    // -----------------------------------------------------------------------
    // Comments
    // -----------------------------------------------------------------------

    public static function handle_add_comment(): void {
        check_admin_referer( 'kss_prod_add_comment' );
        if ( ! current_user_can( 'kss_prod' ) ) wp_die( 'Unauthorized' );

        $event_id = (int) ( $_POST['event_id'] ?? 0 );
        $asset_id = (int) ( $_POST['asset_id'] ?? 0 );
        $comment  = sanitize_textarea_field( $_POST['comment'] ?? '' );
        $event    = $event_id ? KSS_DB::get_event( $event_id ) : null;

        if ( ! $event || $comment === '' ) {
            self::redirect_to_card( $event_id );
        }

        $asset      = $asset_id ? KSS_Prod::get_asset( $asset_id ) : null;
        $version_id = 0;
        if ( $asset && $asset->type === 'file' ) {
            $latest     = KSS_Prod::get_latest_version( $asset_id );
            $version_id = $latest ? (int) $latest->id : 0;
        }

        KSS_Prod::add_comment( $event_id, $asset ? $asset_id : null, $version_id ?: null, get_current_user_id(), $comment );
        KSS_Prod_Mailer::notify_new_comment( $event, $asset, get_current_user_id(), $comment );

        self::redirect_to_card( $event_id );
    }

    // -----------------------------------------------------------------------
    // Settings
    // -----------------------------------------------------------------------

    public static function handle_save_settings(): void {
        check_admin_referer( 'kss_prod_save_settings' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $checklist = [];
        foreach ( (array) ( $_POST['step_title'] ?? [] ) as $i => $title ) {
            $title = sanitize_text_field( $title );
            if ( $title === '' ) continue;
            $checklist[] = [
                'title'    => $title,
                'offset'   => (int) ( $_POST['step_offset'][ $i ] ?? 0 ),
                'assignee' => (int) ( $_POST['step_assignee'][ $i ] ?? 0 ),
            ];
        }

        $slots = [];
        foreach ( (array) ( $_POST['slot_title'] ?? [] ) as $i => $title ) {
            $title = sanitize_text_field( $title );
            if ( $title === '' ) continue;
            $slots[] = [
                'title' => $title,
                'kind'  => in_array( $_POST['slot_kind'][ $i ] ?? '', [ 'poster', 'cover', 'other' ], true )
                            ? $_POST['slot_kind'][ $i ] : 'other',
                'type'  => ( $_POST['slot_type'][ $i ] ?? '' ) === 'text' ? 'text' : 'file',
            ];
        }

        $digest_time = sanitize_text_field( $_POST['digest_time'] ?? '07:00' );
        if ( ! preg_match( '/^\d{2}:\d{2}$/', $digest_time ) ) $digest_time = '07:00';

        KSS_Prod::save_settings( [
            'checklist_template' => $checklist,
            'slot_template'      => $slots,
            'digest_enabled'     => isset( $_POST['digest_enabled'] ) ? 1 : 0,
            'digest_time'        => $digest_time,
        ] );

        KSS_Prod_Mailer::reschedule_digest();

        wp_redirect( admin_url( 'admin.php?page=kss-produkcia&kss_action=nastavenia&kss_saved=1' ) );
        exit;
    }
}
