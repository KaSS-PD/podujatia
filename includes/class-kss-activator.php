<?php
defined( 'ABSPATH' ) || exit;

class KSS_Activator {

    public static function activate(): void {
        self::create_tables();
        self::create_role();
        self::preload_data();
        // CPT must be registered before flushing so WordPress picks up the new slug.
        KSS_CPT::register_cpt();
        KSS_CPT::register_taxonomy();
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        // Tables are intentionally kept on deactivation.
        wp_clear_scheduled_hook( 'kss_release_expired_holds' );
        wp_clear_scheduled_hook( 'kss_prod_daily_digest' );
    }

    // -----------------------------------------------------------------------
    // DB schema
    // -----------------------------------------------------------------------

    private static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = [];

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_venues (
            id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name       VARCHAR(255) NOT NULL,
            address    TEXT,
            type       VARCHAR(100),
            notes      TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_halls (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            venue_id    INT UNSIGNED NOT NULL,
            name        VARCHAR(255) NOT NULL,
            capacity    INT UNSIGNED NOT NULL DEFAULT 0,
            layout_type ENUM('numbered','unnumbered') NOT NULL DEFAULT 'numbered',
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY venue_id (venue_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_seats (
            id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
            hall_id        INT UNSIGNED NOT NULL,
            section        VARCHAR(100) NOT NULL DEFAULT '',
            row_order      SMALLINT     NOT NULL DEFAULT 0,
            row_label      VARCHAR(20)  NOT NULL DEFAULT '',
            seat_number    SMALLINT     NOT NULL DEFAULT 0,
            seat_side      ENUM('P','Ľ','C') NOT NULL DEFAULT 'C',
            seat_label     VARCHAR(20)  NOT NULL DEFAULT '',
            x_pos          FLOAT        NOT NULL DEFAULT 0,
            y_pos          FLOAT        NOT NULL DEFAULT 0,
            level          ENUM('ground','balcony') NOT NULL DEFAULT 'ground',
            entrance       VARCHAR(100) NOT NULL DEFAULT '',
            price_tier     TINYINT      NOT NULL DEFAULT 1,
            visible_online TINYINT(1)   NOT NULL DEFAULT 1,
            rotation       SMALLINT     NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY hall_id (hall_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_blockings (
            id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            hall_id    INT UNSIGNED NOT NULL,
            name       VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY hall_id (hall_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_blocking_seats (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            blocking_id INT UNSIGNED NOT NULL,
            seat_id     INT UNSIGNED NOT NULL,
            variant     TINYINT      NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY blocking_seat (blocking_id, seat_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_discounts (
            id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id   INT UNSIGNED NULL DEFAULT NULL,
            name       VARCHAR(255) NOT NULL,
            type       ENUM('percent','fixed','zero') NOT NULL DEFAULT 'percent',
            value      DECIMAL(10,2) NOT NULL DEFAULT 0,
            active     TINYINT(1) NOT NULL DEFAULT 1,
            sort_order SMALLINT   NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY event_id (event_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_events (
            id                        INT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id                   INT UNSIGNED NULL DEFAULT NULL,
            venue_id                  INT UNSIGNED NOT NULL DEFAULT 0,
            hall_id                   INT UNSIGNED NOT NULL DEFAULT 0,
            location_text             VARCHAR(500) NULL DEFAULT NULL,
            title                     VARCHAR(500) NOT NULL,
            event_type                VARCHAR(20)  NOT NULL DEFAULT 'predstavenie',
            date_start                DATE         NOT NULL,
            time_start                TIME         NOT NULL,
            date_end                  DATE,
            time_end                  TIME,
            cover_image_id            INT UNSIGNED,
            poster_image_id           INT UNSIGNED,
            description               LONGTEXT,
            total_capacity            INT UNSIGNED NOT NULL DEFAULT 0,
            max_pos                   INT UNSIGNED NOT NULL DEFAULT 0,
            max_online                INT UNSIGNED NOT NULL DEFAULT 0,
            is_online                 TINYINT(1)   NOT NULL DEFAULT 0,
            show_on_pos               TINYINT(1)   NOT NULL DEFAULT 0,
            is_unnumbered             TINYINT(1)   NOT NULL DEFAULT 0,
            blocking_id               INT UNSIGNED,
            reserve_from              DATETIME,
            block_from_hours          SMALLINT     NOT NULL DEFAULT 0,
            reservation_validity_days SMALLINT     NOT NULL DEFAULT 3,
            status                    ENUM('draft','active','cancelled') NOT NULL DEFAULT 'draft',
            parent_event_id           INT UNSIGNED NULL DEFAULT NULL,
            gcal_event_id             VARCHAR(255) NULL DEFAULT NULL,
            created_at                DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id    (post_id),
            KEY venue_id   (venue_id),
            KEY hall_id    (hall_id),
            KEY date_start (date_start)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_event_prices (
            id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id INT UNSIGNED NOT NULL,
            tier     TINYINT      NOT NULL,
            name     VARCHAR(255) NOT NULL,
            price    DECIMAL(10,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY event_id (event_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_event_discounts (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id    INT UNSIGNED NOT NULL,
            discount_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_discount (event_id, discount_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_orders (
            id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id        INT UNSIGNED NOT NULL,
            channel         ENUM('pos','online') NOT NULL DEFAULT 'pos',
            customer_name   VARCHAR(255),
            customer_phone  VARCHAR(50),
            payment_method  ENUM('cash','card','online','free') NOT NULL DEFAULT 'cash',
            status          ENUM('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
            cashier_user_id INT UNSIGNED,
            total           DECIMAL(10,2) NOT NULL DEFAULT 0,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id   (event_id),
            KEY created_at (created_at)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_tickets (
            id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id             INT UNSIGNED NOT NULL,
            event_id             INT UNSIGNED NOT NULL,
            seat_id              INT UNSIGNED,
            price_tier           TINYINT      NOT NULL DEFAULT 1,
            price                DECIMAL(10,2) NOT NULL DEFAULT 0,
            discount_id          INT UNSIGNED,
            status               ENUM('soft_reserved','reserved','sold','cancelled','used') NOT NULL DEFAULT 'sold',
            qr_hash              VARCHAR(64)  NOT NULL,
            soft_reserve_expires_at DATETIME,
            created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY qr_hash   (qr_hash),
            KEY order_id         (order_id),
            KEY event_id         (event_id),
            KEY seat_id          (seat_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_entry_log (
            id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id         INT UNSIGNED,
            scanned_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            result            ENUM('valid','already_used','invalid') NOT NULL,
            scanned_by_user_id INT UNSIGNED,
            PRIMARY KEY (id),
            KEY ticket_id  (ticket_id),
            KEY scanned_at (scanned_at)
        ) {$charset};";

        foreach ( $sql as $query ) {
            dbDelta( $query );
        }

        self::create_prod_tables();

        update_option( 'kss_db_version', KSS_VERSION );
    }

    /** Production module tables (checklist, asset slots, file versions, comments). */
    private static function create_prod_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = [];

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_prod_tasks (
            id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id         INT UNSIGNED NOT NULL,
            title            VARCHAR(500) NOT NULL,
            deadline         DATE NULL DEFAULT NULL,
            assignee_user_id INT UNSIGNED NULL DEFAULT NULL,
            is_done          TINYINT(1)   NOT NULL DEFAULT 0,
            done_at          DATETIME NULL DEFAULT NULL,
            done_by          INT UNSIGNED NULL DEFAULT NULL,
            sort_order       SMALLINT     NOT NULL DEFAULT 0,
            created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY deadline (deadline)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_prod_assets (
            id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id         INT UNSIGNED NOT NULL,
            title            VARCHAR(500) NOT NULL,
            asset_kind       ENUM('poster','cover','other') NOT NULL DEFAULT 'other',
            type             ENUM('file','text') NOT NULL DEFAULT 'file',
            assignee_user_id INT UNSIGNED NULL DEFAULT NULL,
            deadline         DATE NULL DEFAULT NULL,
            status           ENUM('waiting','review','final') NOT NULL DEFAULT 'waiting',
            text_content     LONGTEXT NULL,
            text_updated_at  DATETIME NULL DEFAULT NULL,
            external_url     VARCHAR(1000) NULL DEFAULT NULL,
            final_version_id INT UNSIGNED NULL DEFAULT NULL,
            sort_order       SMALLINT     NOT NULL DEFAULT 0,
            created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY deadline (deadline)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_prod_asset_versions (
            id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
            asset_id      INT UNSIGNED NOT NULL,
            attachment_id INT UNSIGNED NOT NULL,
            version_no    SMALLINT     NOT NULL DEFAULT 1,
            uploaded_by   INT UNSIGNED NULL DEFAULT NULL,
            created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY asset_id (asset_id)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$wpdb->prefix}kss_prod_comments (
            id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id   INT UNSIGNED NOT NULL,
            asset_id   INT UNSIGNED NULL DEFAULT NULL,
            version_id INT UNSIGNED NULL DEFAULT NULL,
            user_id    INT UNSIGNED NOT NULL,
            comment    TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY asset_id (asset_id)
        ) {$charset};";

        foreach ( $sql as $query ) {
            dbDelta( $query );
        }
    }

    // -----------------------------------------------------------------------
    // WP role
    // -----------------------------------------------------------------------

    private static function create_role(): void {
        if ( ! get_role( 'kss_cashier' ) ) {
            add_role( 'kss_cashier', __( 'KSS Cashier', KSS_TEXT_DOMAIN ), [
                'read'          => true,
                'kss_pos'       => true,
                'kss_entry'     => true,
            ] );
        }
        if ( ! get_role( 'kss_staff' ) ) {
            add_role( 'kss_staff', __( 'KSS Staff', KSS_TEXT_DOMAIN ), [
                'read'          => true,
                'kss_entry'     => true,
            ] );
        }

        // Grant extra caps to admin.
        $admin = get_role( 'administrator' );
        if ( $admin ) {
            foreach ( [ 'kss_pos', 'kss_entry', 'kss_manage' ] as $cap ) {
                $admin->add_cap( $cap );
            }
        }
        $editor = get_role( 'editor' );
        if ( $editor ) {
            $editor->add_cap( 'kss_pos' );
            $editor->add_cap( 'kss_manage' );
        }

        self::add_prod_caps();
    }

    /** Production module capability for admins, editors and staff. */
    private static function add_prod_caps(): void {
        foreach ( [ 'administrator', 'editor', 'kss_staff' ] as $role_name ) {
            $role = get_role( $role_name );
            if ( $role ) {
                $role->add_cap( 'kss_prod' );
            }
        }
    }

    // -----------------------------------------------------------------------
    // Pre-load seed data
    // -----------------------------------------------------------------------

    private static function preload_data(): void {
        // Only seed once.
        if ( get_option( 'kss_data_seeded' ) ) return;

        self::seed_venues_halls();
        self::seed_discounts();

        update_option( 'kss_data_seeded', '1' );
    }

    private static function seed_venues_halls(): void {
        global $wpdb;
        $vt = $wpdb->prefix . 'kss_venues';
        $ht = $wpdb->prefix . 'kss_halls';

        // Dom kultúry
        $wpdb->insert( $vt, [ 'name' => 'Dom kultúry', 'type' => 'kultúrny dom' ] );
        $dk_id = $wpdb->insert_id;
        $wpdb->insert( $ht, [ 'venue_id' => $dk_id, 'name' => 'Hlavná sála',  'capacity' => 500, 'layout_type' => 'numbered' ] );
        $wpdb->insert( $ht, [ 'venue_id' => $dk_id, 'name' => 'Balkón',        'capacity' => 150, 'layout_type' => 'numbered' ] );

        // Kino Baník
        $wpdb->insert( $vt, [ 'name' => 'Kino Baník', 'type' => 'kino' ] );
        $kino_id = $wpdb->insert_id;
        $wpdb->insert( $ht, [ 'venue_id' => $kino_id, 'name' => 'Kino', 'capacity' => 300, 'layout_type' => 'numbered' ] );

        // Zimný štadión
        $wpdb->insert( $vt, [ 'name' => 'Zimný štadión', 'type' => 'štadión' ] );
        $zs_id = $wpdb->insert_id;
        $wpdb->insert( $ht, [ 'venue_id' => $zs_id, 'name' => 'Zimný štadión', 'capacity' => 500, 'layout_type' => 'unnumbered' ] );

        // Športová hala
        $wpdb->insert( $vt, [ 'name' => 'Športová hala', 'type' => 'hala' ] );
        $sh_id = $wpdb->insert_id;
        $wpdb->insert( $ht, [ 'venue_id' => $sh_id, 'name' => 'Športová hala',    'capacity' => 500, 'layout_type' => 'unnumbered' ] );
        $wpdb->insert( $ht, [ 'venue_id' => $sh_id, 'name' => 'Športová hala V2', 'capacity' => 500, 'layout_type' => 'unnumbered' ] );

        // Galéria Imricha Vysočana
        $wpdb->insert( $vt, [ 'name' => 'Galéria Imricha Vysočana', 'type' => 'galéria' ] );
        $gal_id = $wpdb->insert_id;
        $wpdb->insert( $ht, [ 'venue_id' => $gal_id, 'name' => 'Galéria', 'capacity' => 0, 'layout_type' => 'unnumbered' ] );

        // Outdoor venues (each gets one hall "Vonkajší priestor")
        foreach ( [ 'Marianský vršok', 'Námestie slobody', 'Mestský park', 'Lesopark' ] as $outdoor ) {
            $wpdb->insert( $vt, [ 'name' => $outdoor, 'type' => 'vonkajší priestor' ] );
            $ov_id = $wpdb->insert_id;
            $wpdb->insert( $ht, [ 'venue_id' => $ov_id, 'name' => 'Vonkajší priestor', 'capacity' => 0, 'layout_type' => 'unnumbered' ] );
        }

        // Pre-build Hlavná sála seats (PRÍZEMIE only — full numbered layout).
        $hs_hall_id = $wpdb->get_var(
            $wpdb->prepare( "SELECT id FROM {$ht} WHERE venue_id = %d AND name = 'Hlavná sála'", $dk_id )
        );
        if ( $hs_hall_id ) {
            self::seed_hlavna_sala( (int) $hs_hall_id );
        }

        // Pre-build Balkón seats.
        $bal_hall_id = $wpdb->get_var(
            $wpdb->prepare( "SELECT id FROM {$ht} WHERE venue_id = %d AND name = 'Balkón'", $dk_id )
        );
        if ( $bal_hall_id ) {
            self::seed_balkon( (int) $bal_hall_id );
        }
    }

    /**
     * Seed Hlavná sála: rows I–XIV, 10 seats each side (P/Ľ), PRÍZEMIE section.
     * Also adds placeholder rows for NULTÝ RAD (row_order=0) and PRÍSTAVKY.
     */
    private static function seed_hlavna_sala( int $hall_id ): void {
        $roman = [ 'I.','II.','III.','IV.','V.','VI.','VII.','VIII.','IX.','X.','XI.','XII.','XIII.','XIV.' ];
        $seats  = [];
        $row_w  = 25;  // px per seat cell
        $row_h  = 28;  // px per row

        // PRÍZEMIE rows I–XIV
        foreach ( $roman as $ri => $label ) {
            $row_order = $ri + 1; // 1-based; 0 reserved for Nultý rad
            $y = 100 + $ri * $row_h;
            $center_x = 280; // canvas center

            // Right side: 1P..10P (left-to-right from center)
            for ( $n = 1; $n <= 10; $n++ ) {
                $seats[] = [
                    'hall_id'        => $hall_id,
                    'section'        => 'PRÍZEMIE',
                    'row_order'      => $row_order,
                    'row_label'      => $label,
                    'seat_number'    => $n,
                    'seat_side'      => 'P',
                    'seat_label'     => $n . 'P',
                    'x_pos'          => $center_x + ( $n - 1 ) * $row_w + 2,
                    'y_pos'          => $y,
                    'level'          => 'ground',
                    'entrance'       => 'Hlavný vchod',
                    'price_tier'     => 1,
                    'visible_online' => 1,
                    'rotation'       => 0,
                ];
            }
            // Left side: 1Ľ..10Ľ (right-to-left from center)
            for ( $n = 1; $n <= 10; $n++ ) {
                $seats[] = [
                    'hall_id'        => $hall_id,
                    'section'        => 'PRÍZEMIE',
                    'row_order'      => $row_order,
                    'row_label'      => $label,
                    'seat_number'    => $n,
                    'seat_side'      => 'Ľ',
                    'seat_label'     => $n . 'Ľ',
                    'x_pos'          => $center_x - $n * $row_w + $row_w - 2,
                    'y_pos'          => $y,
                    'level'          => 'ground',
                    'entrance'       => 'Hlavný vchod',
                    'price_tier'     => 1,
                    'visible_online' => 1,
                    'rotation'       => 0,
                ];
            }
        }

        // NULTÝ RAD placeholder (row_order = 0, 10 seats P + 10 Ľ)
        $y0 = 100 + 14 * $row_h + 10; // below main rows
        for ( $n = 1; $n <= 10; $n++ ) {
            foreach ( [ 'P', 'Ľ' ] as $side ) {
                $x = ( $side === 'P' )
                    ? 280 + ( $n - 1 ) * $row_w + 2
                    : 280 - $n * $row_w + $row_w - 2;
                $seats[] = [
                    'hall_id'        => $hall_id,
                    'section'        => 'NULTÝ RAD',
                    'row_order'      => 0,
                    'row_label'      => '0.',
                    'seat_number'    => $n,
                    'seat_side'      => $side,
                    'seat_label'     => $n . $side,
                    'x_pos'          => $x,
                    'y_pos'          => $y0,
                    'level'          => 'ground',
                    'entrance'       => 'Hlavný vchod',
                    'price_tier'     => 1,
                    'visible_online' => 1,
                    'rotation'       => 0,
                ];
            }
        }

        KSS_DB::bulk_insert_seats( $seats );
    }

    /**
     * Seed Balkón: three sections with rows I–V each.
     */
    private static function seed_balkon( int $hall_id ): void {
        $roman  = [ 'I.','II.','III.','IV.','V.' ];
        $seats  = [];
        $row_w  = 25;
        $row_h  = 28;

        // BALKÓN STRED: rows I–V, 8 seats each side
        foreach ( $roman as $ri => $label ) {
            $y = 50 + $ri * $row_h;
            $cx = 280;
            for ( $n = 1; $n <= 8; $n++ ) {
                foreach ( [ 'P', 'Ľ' ] as $side ) {
                    $x = ( $side === 'P' )
                        ? $cx + ( $n - 1 ) * $row_w + 2
                        : $cx - $n * $row_w + $row_w - 2;
                    $seats[] = [
                        'hall_id'        => $hall_id,
                        'section'        => 'BALKÓN STRED',
                        'row_order'      => $ri + 1,
                        'row_label'      => $label,
                        'seat_number'    => $n,
                        'seat_side'      => $side,
                        'seat_label'     => $n . $side,
                        'x_pos'          => $x,
                        'y_pos'          => $y,
                        'level'          => 'balcony',
                        'entrance'       => 'Balkón',
                        'price_tier'     => 2,
                        'visible_online' => 1,
                        'rotation'       => 0,
                    ];
                }
            }
        }

        // BALKÓN ĽAVÝ BOK: diagonal, rows I–V, 4 seats each
        foreach ( $roman as $ri => $label ) {
            for ( $n = 1; $n <= 4; $n++ ) {
                $seats[] = [
                    'hall_id'        => $hall_id,
                    'section'        => 'BALKÓN ĽAVÝ BOK',
                    'row_order'      => $ri + 1,
                    'row_label'      => $label,
                    'seat_number'    => $n,
                    'seat_side'      => 'C',
                    'seat_label'     => (string)$n,
                    'x_pos'          => 40 + $n * $row_w + $ri * 10,
                    'y_pos'          => 50 + $ri * $row_h,
                    'level'          => 'balcony',
                    'entrance'       => 'Balkón',
                    'price_tier'     => 2,
                    'visible_online' => 1,
                    'rotation'       => -15,
                ];
            }
        }

        // BALKÓN PRAVÝ BOK: mirror of left
        foreach ( $roman as $ri => $label ) {
            for ( $n = 1; $n <= 4; $n++ ) {
                $seats[] = [
                    'hall_id'        => $hall_id,
                    'section'        => 'BALKÓN PRAVÝ BOK',
                    'row_order'      => $ri + 1,
                    'row_label'      => $label,
                    'seat_number'    => $n,
                    'seat_side'      => 'C',
                    'seat_label'     => (string)$n,
                    'x_pos'          => 560 - $n * $row_w - $ri * 10,
                    'y_pos'          => 50 + $ri * $row_h,
                    'level'          => 'balcony',
                    'entrance'       => 'Balkón',
                    'price_tier'     => 2,
                    'visible_online' => 1,
                    'rotation'       => 15,
                ];
            }
        }

        KSS_DB::bulk_insert_seats( $seats );
    }

    // -----------------------------------------------------------------------
    // Public seeding entry point (called from admin when hall is empty).
    // -----------------------------------------------------------------------

    public static function seed_for_hall( int $hall_id, string $type ): void {
        if ( $type === 'balkon' ) {
            self::seed_balkon( $hall_id );
        } else {
            self::seed_hlavna_sala( $hall_id );
        }
    }

    // -----------------------------------------------------------------------
    // Live-site migration: add event_id column if missing (e.g. after plugin update).
    // -----------------------------------------------------------------------

    public static function maybe_upgrade(): void {
        global $wpdb;

        $discounts = $wpdb->prefix . 'kss_discounts';
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$discounts} LIKE 'event_id'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$discounts} ADD COLUMN event_id INT UNSIGNED NULL DEFAULT NULL AFTER id, ADD KEY event_id (event_id)" );
        }

        $bs = $wpdb->prefix . 'kss_blocking_seats';
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$bs} LIKE 'variant'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$bs} ADD COLUMN variant TINYINT NOT NULL DEFAULT 0 AFTER seat_id" );
        }

        $ev = $wpdb->prefix . 'kss_events';
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'post_id'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN post_id INT UNSIGNED NULL DEFAULT NULL AFTER id" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'event_type'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN event_type VARCHAR(20) NOT NULL DEFAULT 'predstavenie' AFTER description" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'show_on_pos'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN show_on_pos TINYINT(1) NOT NULL DEFAULT 0 AFTER is_online" );
            // Existing active events → make them visible in POS.
            $wpdb->query( "UPDATE {$ev} SET show_on_pos = 1 WHERE status = 'active'" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'location_text'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN location_text VARCHAR(500) NULL DEFAULT NULL AFTER hall_id" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'poster_image_id'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN poster_image_id INT UNSIGNED NULL DEFAULT NULL AFTER cover_image_id" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'parent_event_id'" ) ) ) {
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN parent_event_id INT UNSIGNED NULL DEFAULT NULL" );
        }
        if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$ev} LIKE 'gcal_event_id'" ) ) ) {
            // v1.2.0: väzba na udalosť v Google kalendári (KSS_GCal).
            $wpdb->query( "ALTER TABLE {$ev} ADD COLUMN gcal_event_id VARCHAR(255) NULL DEFAULT NULL" );
        }

        // Production module (v1.1.0): tables + capability for existing installs
        // where the activator does not re-run on plugin update.
        if ( version_compare( (string) get_option( 'kss_prod_db_version', '0' ), '1.1.0', '<' ) ) {
            self::create_prod_tables();
            self::add_prod_caps();
            update_option( 'kss_prod_db_version', '1.1.0' );
        }
    }

    private static function seed_discounts(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'kss_discounts';
        $discounts = [
            [ 'Deti a študenti',       'percent', 50,  1,  1 ],
            [ 'Deti do 3 rokov',       'zero',     0,  1,  2 ],
            [ 'FK\'93 Člen',           'percent', 20,  1,  3 ],
            [ 'FK\'93 ZŤP',            'zero',     0,  1,  4 ],
            [ 'La Pointe',             'percent', 25,  1,  5 ],
            [ 'Nulová vstupenka',      'zero',     0,  1,  6 ],
            [ 'Premium',               'percent', -10, 1,  7 ], // premium = markup, handle as negative discount
            [ 'Zadarmo',               'zero',     0,  1,  8 ],
            [ 'Zľavené vstupné',       'percent', 50,  1,  9 ],
            [ 'ZŤP a sprievod ZŤP',   'percent', 50,  1, 10 ],
        ];
        foreach ( $discounts as [ $name, $type, $value, $active, $sort_order ] ) {
            $wpdb->insert( $table, compact( 'name', 'type', 'value', 'active', 'sort_order' ) );
        }
    }
}
