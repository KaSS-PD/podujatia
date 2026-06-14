<?php
defined( 'ABSPATH' ) || exit;

class KSS_Admin {

    public static function init(): void {
        add_action( 'admin_menu',            [ __CLASS__, 'register_menus' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );
        add_action( 'admin_head', function () {
            echo '<style>'
                . '#adminmenu a[href="admin.php?page=kss-seat-map-editor"]{display:none!important}'
                . '#adminmenu a[href="admin.php?page=kss-pos"]{display:none!important}'
                . '#adminmenu a[href="admin.php?page=kss-mig-timetable"]{display:none!important}'
                . '</style>';
        } );
        add_action( 'admin_post_kss_save_venue',    [ __CLASS__, 'handle_save_venue' ] );
        add_action( 'admin_post_kss_delete_venue',  [ __CLASS__, 'handle_delete_venue' ] );
        add_action( 'admin_post_kss_save_hall',      [ __CLASS__, 'handle_save_hall' ] );
        add_action( 'admin_post_kss_delete_hall',    [ __CLASS__, 'handle_delete_hall' ] );
        add_action( 'admin_post_kss_duplicate_hall', [ __CLASS__, 'handle_duplicate_hall' ] );
        add_action( 'admin_post_kss_save_blocking', [ __CLASS__, 'handle_save_blocking' ] );
        add_action( 'admin_post_kss_delete_blocking', [ __CLASS__, 'handle_delete_blocking' ] );
        add_action( 'admin_post_kss_save_event',      [ __CLASS__, 'handle_save_event' ] );
        add_action( 'admin_post_kss_delete_event',    [ __CLASS__, 'handle_delete_event' ] );
        add_action( 'admin_post_kss_duplicate_event', [ __CLASS__, 'handle_duplicate_event' ] );
        add_action( 'admin_post_kss_seed_hall',       [ __CLASS__, 'handle_seed_hall' ] );
        add_action( 'admin_post_kss_save_seat_layout', [ __CLASS__, 'handle_save_seat_layout' ] );
        add_action( 'admin_post_kss_import_seats_csv', [ __CLASS__, 'handle_import_seats_csv' ] );
        add_action( 'wp_ajax_kss_get_halls',        [ __CLASS__, 'ajax_get_halls' ] );
        add_action( 'wp_ajax_kss_get_blockings',          [ __CLASS__, 'ajax_get_blockings' ] );
        add_action( 'wp_ajax_kss_get_blocking_variants',  [ __CLASS__, 'ajax_get_blocking_variants' ] );
        add_action( 'wp_ajax_kss_export_seats_csv', [ __CLASS__, 'ajax_export_seats_csv' ] );
        add_action( 'wp_ajax_kss_get_seats',        [ __CLASS__, 'ajax_get_seats' ] );
        add_action( 'wp_ajax_kss_search_events',     [ __CLASS__, 'ajax_search_events' ] );
    }

    // -----------------------------------------------------------------------
    // Menu registration
    // -----------------------------------------------------------------------

    public static function register_menus(): void {
        add_menu_page(
            __( 'KaSS', KSS_TEXT_DOMAIN ),
            __( 'KaSS', KSS_TEXT_DOMAIN ),
            'manage_options',
            'kss-ticketing',
            [ __CLASS__, 'page_events' ],
            'dashicons-tickets-alt',
            30
        );
        add_submenu_page( 'kss-ticketing', __( 'Podujatia', KSS_TEXT_DOMAIN ),  __( 'Podujatia', KSS_TEXT_DOMAIN ),  'kss_manage',     'kss-ticketing',       [ __CLASS__, 'page_events' ] );
        add_submenu_page( 'kss-ticketing', __( 'Priestory', KSS_TEXT_DOMAIN ),  __( 'Priestory', KSS_TEXT_DOMAIN ),  'kss_manage',     'kss-venues',          [ __CLASS__, 'page_venues' ] );
        add_submenu_page( 'kss-ticketing', __( 'Blokovania', KSS_TEXT_DOMAIN ), __( 'Blokovania', KSS_TEXT_DOMAIN ), 'kss_manage',     'kss-blockings',       [ __CLASS__, 'page_blockings' ] );
        add_submenu_page( 'kss-ticketing', __( 'Kategórie', KSS_TEXT_DOMAIN ),  __( 'Kategórie', KSS_TEXT_DOMAIN ),  'kss_manage',     'edit-tags.php?taxonomy=kss_event_cat&post_type=kss_event', null );
        add_submenu_page( 'kss-ticketing', __( 'Uzávierky', KSS_TEXT_DOMAIN ),  __( 'Uzávierky', KSS_TEXT_DOMAIN ),  'manage_options', 'kss-reports',         [ 'KSS_Reports', 'page_reports' ] );
        add_submenu_page( 'kss-ticketing', __( 'Mapa miest', KSS_TEXT_DOMAIN ), __( 'Mapa miest', KSS_TEXT_DOMAIN ), 'kss_manage',     'kss-seat-map-editor', [ __CLASS__, 'page_seat_map_editor' ] );
        add_submenu_page( 'kss-ticketing', __( 'Pokladňa', KSS_TEXT_DOMAIN ),   __( 'Pokladňa', KSS_TEXT_DOMAIN ),   'kss_pos',        'kss-pos',             [ 'KSS_POS', 'page_pos' ] );
        add_submenu_page( 'kss-ticketing', 'Migrácia Timetable', 'Migrácia Timetable', 'manage_options', 'kss-mig-timetable', [ __CLASS__, 'page_migration_timetable' ] );
    }

    // -----------------------------------------------------------------------
    // Assets
    // -----------------------------------------------------------------------

    public static function enqueue_scripts( string $hook ): void {
        $page    = sanitize_key( $_GET['page'] ?? '' );
        $is_editor   = $page === 'kss-seat-map-editor';
        $is_blocking = $page === 'kss-blockings';

        $is_event_edit = $page === 'kss-ticketing' && ( sanitize_key( $_GET['kss_action'] ?? '' ) === 'edit' );

        if ( $is_editor || $is_blocking || $is_event_edit ) {
            wp_enqueue_media();
            wp_enqueue_script(
                'kss-seat-renderer',
                KSS_PLUGIN_URL . 'assets/js/kss-seat-renderer.js',
                [],
                KSS_VERSION,
                true
            );
            wp_enqueue_script(
                'kss-seat-map-editor',
                KSS_PLUGIN_URL . 'assets/js/seat-map-editor.js',
                [ 'jquery', 'wp-util', 'kss-seat-renderer' ],
                KSS_VERSION,
                true
            );
            wp_enqueue_style( 'kss-seat-map-editor', KSS_PLUGIN_URL . 'assets/css/seat-map-editor.css', [], KSS_VERSION );
            wp_localize_script( 'kss-seat-map-editor', 'KSS_Editor', [
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'kss_editor' ),
                'i18n'     => [
                    'confirm_delete' => __( 'Vymazať vybrané miesta?', KSS_TEXT_DOMAIN ),
                    'unsaved'        => __( 'Máte neuložené zmeny. Naozaj chcete odísť?', KSS_TEXT_DOMAIN ),
                ],
            ] );
        }

        // Admin general styles on all KSS pages.
        if ( strpos( $hook, 'kss' ) !== false || strpos( $page, 'kss' ) !== false ) {
            wp_enqueue_style( 'kss-admin', KSS_PLUGIN_URL . 'assets/css/admin.css', [], KSS_VERSION );
            wp_enqueue_script( 'kss-admin', KSS_PLUGIN_URL . 'assets/js/admin.js', [ 'jquery' ], KSS_VERSION, true );
            wp_localize_script( 'kss-admin', 'KSS_Admin', [
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'kss_admin' ),
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // Pages
    // -----------------------------------------------------------------------

    public static function page_events(): void {
        $action   = sanitize_key( $_GET['kss_action'] ?? 'list' );
        $event_id = (int) ( $_GET['event_id'] ?? 0 );

        if ( $action === 'edit' ) {
            $event     = $event_id ? KSS_DB::get_event( $event_id ) : null;
            $prices    = $event_id ? KSS_DB::get_event_prices( $event_id ) : [];
            $discounts = $event_id ? KSS_DB::get_event_discounts( $event_id ) : [];
            $venues    = KSS_DB::get_venues();
            require KSS_PLUGIN_DIR . 'admin/views/events/edit.php';
        } else {
            $today = current_time( 'Y-m-d' );
            $all_events = KSS_DB::get_events();
            // Auto-sync events that don't yet have a WP post.
            // Also ensure Avada page title bar is hidden for all event posts.
            foreach ( $all_events as $ev ) {
                if ( empty( $ev->post_id ) ) {
                    KSS_CPT::sync_post( (array) $ev, (int) $ev->id );
                } else {
                    $pid = (int) $ev->post_id;
                    $fusion = get_post_meta( $pid, '_fusion', true );
                    if ( ! is_array( $fusion ) ) $fusion = [];
                    if ( ( $fusion['page_title_bar'] ?? '' ) !== 'hide' ) {
                        $fusion['page_title_bar'] = 'hide';
                        update_post_meta( $pid, '_fusion', $fusion );
                    }
                }
            }
            // Re-fetch and split into upcoming / past.
            $all_events    = KSS_DB::get_events();
            $events_upcoming = array_filter( $all_events, function( $e ) use ( $today ) { return $e->date_start >= $today; } );
            $events_past     = array_filter( $all_events, function( $e ) use ( $today ) { return $e->date_start < $today; } );
            // Upcoming ascending, past descending (most recent first).
            usort( $events_upcoming, function( $a, $b ) { return strcmp( $a->date_start . $a->time_start, $b->date_start . $b->time_start ); } );
            // Build master/child lookup maps for the list view.
            $master_ids = [];
            foreach ( $all_events as $e ) {
                if ( ! empty( $e->parent_event_id ) ) {
                    $master_ids[ (int) $e->parent_event_id ] = true;
                }
            }
            $event_titles = array_column( $all_events, 'title', 'id' );
            require KSS_PLUGIN_DIR . 'admin/views/events/list.php';
        }
    }

    public static function page_venues(): void {
        $action   = sanitize_key( $_GET['kss_action'] ?? 'list' );
        $venue_id = (int) ( $_GET['venue_id'] ?? 0 );
        $hall_id  = (int) ( $_GET['hall_id']  ?? 0 );

        if ( $action === 'edit_venue' ) {
            $venue = $venue_id ? KSS_DB::get_venue( $venue_id ) : null;
            require KSS_PLUGIN_DIR . 'admin/views/venues/edit-venue.php';
        } elseif ( $action === 'edit_hall' ) {
            $hall  = $hall_id  ? KSS_DB::get_hall( $hall_id )  : null;
            $venue = KSS_DB::get_venue( $hall ? (int)$hall->venue_id : $venue_id );
            require KSS_PLUGIN_DIR . 'admin/views/venues/edit-hall.php';
        } else {
            $venues = KSS_DB::get_venues();
            require KSS_PLUGIN_DIR . 'admin/views/venues/list.php';
        }
    }

    public static function page_seat_map_editor(): void {
        $hall_id        = (int) ( $_GET['hall_id'] ?? 0 );
        $venues         = KSS_DB::get_venues();
        $hall           = $hall_id ? KSS_DB::get_hall( $hall_id ) : null;
        $current_venue_id = $hall ? (int)$hall->venue_id : 0;
        $halls          = $current_venue_id ? KSS_DB::get_halls( $current_venue_id ) : [];
        $seats          = $hall_id ? KSS_DB::get_seats( $hall_id ) : [];
        require KSS_PLUGIN_DIR . 'admin/views/seat-map-editor/editor.php';
    }

    public static function page_blockings(): void {
        $action      = sanitize_key( $_GET['kss_action'] ?? 'list' );
        $blocking_id = (int) ( $_GET['blocking_id'] ?? 0 );

        if ( $action === 'edit' ) {
            $blocking  = $blocking_id ? KSS_Blocking::get( $blocking_id ) : null;
            $venues    = KSS_DB::get_venues();
            $hall_id   = $blocking ? (int)$blocking->hall_id : (int)( $_GET['hall_id'] ?? 0 );
            $hall      = $hall_id ? KSS_DB::get_hall( $hall_id ) : null;
            $venue_id  = $hall ? (int)$hall->venue_id : 0;
            $halls     = $venue_id ? KSS_DB::get_halls( $venue_id ) : [];
            $seats     = $hall_id ? KSS_DB::get_seats( $hall_id ) : [];
            $blocked   = $blocking_id ? KSS_Blocking::get_seats_data( $blocking_id ) : [];
            require KSS_PLUGIN_DIR . 'admin/views/blockings/edit.php';
        } else {
            $blockings = KSS_Blocking::get_all();
            require KSS_PLUGIN_DIR . 'admin/views/blockings/list.php';
        }
    }

    public static function page_migration_timetable(): void {
        require_once KSS_PLUGIN_DIR . 'admin/migration-timetable.php';
        kss_mig_page();
    }

    public static function page_discounts(): void {
        $action      = sanitize_key( $_GET['kss_action'] ?? 'list' );
        $discount_id = (int) ( $_GET['discount_id'] ?? 0 );

        if ( $action === 'edit' ) {
            $discount = $discount_id ? KSS_DB::get_discount( $discount_id ) : null;
            require KSS_PLUGIN_DIR . 'admin/views/discounts/edit.php';
        } else {
            $discounts = KSS_DB::get_discounts();
            require KSS_PLUGIN_DIR . 'admin/views/discounts/list.php';
        }
    }

    // -----------------------------------------------------------------------
    // Form handlers
    // -----------------------------------------------------------------------

    public static function handle_save_venue(): void {
        check_admin_referer( 'kss_save_venue' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $id = (int) ( $_POST['venue_id'] ?? 0 );
        KSS_DB::save_venue( [
            'name'    => sanitize_text_field( $_POST['name']    ?? '' ),
            'address' => sanitize_textarea_field( $_POST['address'] ?? '' ),
            'type'    => sanitize_text_field( $_POST['type']    ?? '' ),
            'notes'   => sanitize_textarea_field( $_POST['notes'] ?? '' ),
        ], $id );

        wp_redirect( admin_url( 'admin.php?page=kss-venues&kss_saved=1' ) );
        exit;
    }

    public static function handle_delete_venue(): void {
        check_admin_referer( 'kss_delete_venue' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        KSS_DB::delete_venue( (int)( $_POST['venue_id'] ?? 0 ) );
        wp_redirect( admin_url( 'admin.php?page=kss-venues&kss_deleted=1' ) );
        exit;
    }

    public static function handle_save_hall(): void {
        check_admin_referer( 'kss_save_hall' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $id = (int) ( $_POST['hall_id'] ?? 0 );
        KSS_DB::save_hall( [
            'venue_id'    => (int) ( $_POST['venue_id']    ?? 0 ),
            'name'        => sanitize_text_field( $_POST['name']     ?? '' ),
            'capacity'    => (int) ( $_POST['capacity']    ?? 0 ),
            'layout_type' => in_array( $_POST['layout_type'] ?? '', [ 'numbered','unnumbered' ] )
                                ? $_POST['layout_type'] : 'numbered',
        ], $id );

        wp_redirect( admin_url( 'admin.php?page=kss-venues&kss_saved=1' ) );
        exit;
    }

    public static function handle_delete_hall(): void {
        check_admin_referer( 'kss_delete_hall' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        $hall_id = (int)( $_POST['hall_id'] ?? 0 );
        KSS_DB::delete_seats_for_hall( $hall_id );
        KSS_DB::delete_hall( $hall_id );
        wp_redirect( admin_url( 'admin.php?page=kss-venues&kss_deleted=1' ) );
        exit;
    }

    public static function handle_duplicate_hall(): void {
        check_admin_referer( 'kss_duplicate_hall' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $src_id = (int)( $_POST['hall_id'] ?? 0 );
        if ( ! $src_id ) wp_die( 'Missing hall_id' );

        $src = KSS_DB::get_hall( $src_id );
        if ( ! $src ) wp_die( 'Hall not found' );

        // Create copy of the hall record.
        $new_id = KSS_DB::save_hall( [
            'venue_id'    => (int) $src->venue_id,
            'name'        => $src->name . ' (kópia)',
            'capacity'    => (int) $src->capacity,
            'layout_type' => $src->layout_type,
        ] );

        if ( $new_id ) {
            // Copy all seats, pointing to the new hall.
            $seats = KSS_DB::get_seats( $src_id );
            global $wpdb;
            foreach ( $seats as $seat ) {
                $data = (array) $seat;
                unset( $data['id'] );
                $data['hall_id'] = $new_id;
                $wpdb->insert( KSS_DB::seats(), $data );
            }

            // Copy hall elements (SVG decorations).
            $elements = get_option( 'kss_hall_elements_' . $src_id, [] );
            if ( $elements ) {
                update_option( 'kss_hall_elements_' . $new_id, $elements, false );
            }
        }

        wp_redirect( admin_url( 'admin.php?page=kss-venues&kss_saved=1' ) );
        exit;
    }

    public static function handle_save_discount(): void {
        check_admin_referer( 'kss_save_discount' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $id   = (int)( $_POST['discount_id'] ?? 0 );
        $data = [
            'name'       => sanitize_text_field( $_POST['name'] ?? '' ),
            'type'       => in_array( $_POST['type'] ?? '', [ 'percent','fixed','zero' ] ) ? $_POST['type'] : 'percent',
            'value'      => (float)( $_POST['value'] ?? 0 ),
            'active'     => isset( $_POST['active'] ) ? 1 : 0,
            'sort_order' => (int)( $_POST['sort_order'] ?? 0 ),
        ];
        if ( $id ) {
            KSS_DB::update( KSS_DB::discounts(), $data, [ 'id' => $id ] );
        } else {
            KSS_DB::insert( KSS_DB::discounts(), $data );
        }

        wp_redirect( admin_url( 'admin.php?page=kss-discounts&kss_saved=1' ) );
        exit;
    }

    public static function handle_delete_discount(): void {
        check_admin_referer( 'kss_delete_discount' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        KSS_DB::delete( KSS_DB::discounts(), [ 'id' => (int)( $_POST['discount_id'] ?? 0 ) ] );
        wp_redirect( admin_url( 'admin.php?page=kss-discounts&kss_deleted=1' ) );
        exit;
    }

    public static function handle_save_blocking(): void {
        check_admin_referer( 'kss_save_blocking' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $id          = (int)( $_POST['blocking_id'] ?? 0 );
        $blocking_id = KSS_Blocking::save( [
            'hall_id' => (int)( $_POST['hall_id'] ?? 0 ),
            'name'    => sanitize_text_field( $_POST['name'] ?? '' ),
        ], $id );

        // Parse [[seat_id, variant], ...] JSON from blocking editor.
        $data_json    = stripslashes( $_POST['blocking_data_json'] ?? '[]' );
        $pairs        = json_decode( $data_json, true );
        $seat_variants = [];
        if ( is_array( $pairs ) ) {
            foreach ( $pairs as $pair ) {
                if ( isset( $pair[0], $pair[1] ) ) {
                    $variant = (int)$pair[1];
                    if ( $variant >= 0 && $variant <= 4 ) {
                        $seat_variants[ (int)$pair[0] ] = $variant;
                    }
                }
            }
        }

        if ( $blocking_id ) {
            KSS_Blocking::save_seats( (int)$blocking_id, $seat_variants );
        }

        wp_redirect( admin_url( 'admin.php?page=kss-blockings&kss_saved=1' ) );
        exit;
    }

    public static function handle_delete_blocking(): void {
        check_admin_referer( 'kss_delete_blocking' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        KSS_Blocking::delete( (int)( $_POST['blocking_id'] ?? 0 ) );
        wp_redirect( admin_url( 'admin.php?page=kss-blockings&kss_deleted=1' ) );
        exit;
    }

    public static function handle_save_event(): void {
        check_admin_referer( 'kss_save_event' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $id = (int)( $_POST['event_id'] ?? 0 );

        // Rebuild prices array from POST.
        $prices = [];
        $tier_labels = [ 1 => 'Cena 1', 2 => 'Cena 2', 3 => 'Cena 3', 4 => 'Cena 4' ];
        if ( ! empty( $_POST['price_tier'] ) ) {
            foreach ( $_POST['price_tier'] as $i => $tier ) {
                $t = (int)$tier;
                $prices[] = [
                    'tier'  => $t,
                    'name'  => $tier_labels[ $t ] ?? ( 'Cena ' . $t ),
                    'price' => (float)( $_POST['price_value'][ $i ] ?? 0 ),
                ];
            }
        }

        $post_data           = $_POST;
        $post_data['prices'] = $prices;

        KSS_Event::save( $post_data, $id );

        wp_redirect( admin_url( 'admin.php?page=kss-ticketing&kss_saved=1' ) );
        exit;
    }

    public static function handle_delete_event(): void {
        check_admin_referer( 'kss_delete_event' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        KSS_Event::delete( (int)( $_POST['event_id'] ?? 0 ) );
        wp_redirect( admin_url( 'admin.php?page=kss-ticketing&kss_deleted=1' ) );
        exit;
    }

    public static function handle_duplicate_event(): void {
        check_admin_referer( 'kss_duplicate_event' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );
        $source_id = (int)( $_POST['event_id'] ?? 0 );
        $new_id    = KSS_Event::duplicate( $source_id );
        if ( $new_id ) {
            wp_redirect( admin_url( 'admin.php?page=kss-ticketing&kss_action=edit&event_id=' . $new_id ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=kss-ticketing' ) );
        }
        exit;
    }

    public static function handle_save_seat_layout(): void {
        check_admin_referer( 'kss_save_seat_layout' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $hall_id  = (int)( $_POST['hall_id'] ?? 0 );
        $json     = stripslashes( $_POST['seats_json'] ?? '[]' );
        $seats    = json_decode( $json, true );
        $el_json  = stripslashes( $_POST['elements_json'] ?? '[]' );
        $elements = json_decode( $el_json, true );

        if ( $hall_id && is_array( $seats ) ) {
            KSS_Seat::save_layout( $hall_id, $seats );
        }
        if ( $hall_id && is_array( $elements ) ) {
            update_option( 'kss_hall_elements_' . $hall_id, $elements, false );
        }

        wp_redirect( add_query_arg( [ 'page' => 'kss-seat-map-editor', 'hall_id' => $hall_id, 'kss_saved' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function handle_import_seats_csv(): void {
        check_admin_referer( 'kss_import_seats_csv' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $hall_id = (int)( $_POST['hall_id'] ?? 0 );
        if ( ! $hall_id || empty( $_FILES['csv_file']['tmp_name'] ) ) {
            wp_redirect( admin_url( 'admin.php?page=kss-seat-map-editor&hall_id=' . $hall_id . '&kss_error=1' ) );
            exit;
        }

        $seats = KSS_Seat::parse_csv( $_FILES['csv_file']['tmp_name'] );
        KSS_Seat::save_layout( $hall_id, $seats );

        wp_redirect( add_query_arg( [ 'page' => 'kss-seat-map-editor', 'hall_id' => $hall_id, 'kss_saved' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    // -----------------------------------------------------------------------
    // AJAX
    // -----------------------------------------------------------------------

    public static function ajax_get_halls(): void {
        check_ajax_referer( 'kss_admin', 'nonce' );
        $venue_id = (int)( $_GET['venue_id'] ?? 0 );
        wp_send_json_success( KSS_DB::get_halls( $venue_id ) );
    }

    public static function ajax_get_blockings(): void {
        check_ajax_referer( 'kss_admin', 'nonce' );
        $hall_id = (int)( $_GET['hall_id'] ?? 0 );
        wp_send_json_success( KSS_DB::get_blockings( $hall_id ) );
    }

    public static function ajax_get_blocking_variants(): void {
        check_ajax_referer( 'kss_admin', 'nonce' );
        $blocking_id = (int)( $_GET['blocking_id'] ?? 0 );
        wp_send_json_success( KSS_DB::get_blocking_variants( $blocking_id ) );
    }

    public static function ajax_export_seats_csv(): void {
        check_ajax_referer( 'kss_editor', 'nonce' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $hall_id = (int)( $_GET['hall_id'] ?? 0 );
        $hall    = KSS_DB::get_hall( $hall_id );
        $csv     = KSS_Seat::export_csv( $hall_id );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="seats-hall-' . $hall_id . '.csv"' );
        echo $csv;
        exit;
    }

    public static function ajax_get_seats(): void {
        check_ajax_referer( 'kss_editor', 'nonce' );
        $hall_id = (int)( $_GET['hall_id'] ?? 0 );
        wp_send_json_success( KSS_DB::get_seats( $hall_id ) );
    }

    public static function ajax_search_events(): void {
        check_ajax_referer( 'kss_search_events' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

        $q       = sanitize_text_field( $_GET['q'] ?? '' );
        $exclude = (int)( $_GET['exclude'] ?? 0 );
        if ( strlen( $q ) < 2 ) wp_send_json_success( [] );

        global $wpdb;
        $table  = $wpdb->prefix . 'kss_events';
        $like   = '%' . $wpdb->esc_like( $q ) . '%';
        $rows   = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, title, date_start FROM {$table}
             WHERE title LIKE %s AND id != %d
             ORDER BY date_start DESC LIMIT 20",
            $like, $exclude
        ) );

        $results = [];
        foreach ( $rows as $row ) {
            $results[] = [
                'id'    => (int) $row->id,
                'label' => $row->title . ' (' . date_i18n( 'd.m.Y', strtotime( $row->date_start ) ) . ')',
            ];
        }
        wp_send_json_success( $results );
    }

    public static function handle_seed_hall(): void {
        check_admin_referer( 'kss_seed_hall' );
        if ( ! current_user_can( 'kss_manage' ) ) wp_die( 'Unauthorized' );

        $hall_id = (int)( $_POST['hall_id'] ?? 0 );
        $hall    = KSS_DB::get_hall( $hall_id );
        if ( ! $hall ) wp_die( 'Sála nenájdená.' );

        // Delete any existing seats first so we don't duplicate.
        KSS_DB::delete_seats_for_hall( $hall_id );

        $name = mb_strtolower( $hall->name );
        if ( str_contains( $name, 'balkón' ) || str_contains( $name, 'balkon' ) ) {
            KSS_Activator::seed_for_hall( $hall_id, 'balkon' );
        } else {
            KSS_Activator::seed_for_hall( $hall_id, 'hlavna_sala' );
        }

        wp_redirect( add_query_arg( [ 'page' => 'kss-seat-map-editor', 'hall_id' => $hall_id, 'kss_saved' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }
}
